<?php

namespace App\Http\Controllers;

use App\Models\Employer;
use App\Models\ProductionOrder;
use App\Support\TenantGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * /storage/{path} — every uploaded file (passports, ID cards, signatures, slips …) is
 * handed out here instead of straight by the web server (security 2026-12-01).
 *
 * BEFORE (the design kept as the way back): public/storage was a link to
 * storage/app/public, so anyone holding a file's address could open it — no sign-in,
 * forever. NOW, once that link is removed: the same addresses still work everywhere in
 * the app, but only for a signed-in person allowed to see that customer's data; who
 * opened what is recorded (file_access_logs). The brand logo / public data files stay open.
 * Way back: STORAGE_FILES_PRIVATE=false, or `php artisan storage:link`.
 *
 * Who sees what:
 *  - not signed in: brand/ and data/ only (login page logo, address list), or a signed link
 *  - staff / admin / super admin: everything
 *  - caretaker: everything, but files of an employer / job they don't look after → no
 *  - customer (employer) account: only their own employer's employee / employer files,
 *    chat / ticket attachments
 *  - Pro Walker Labor accounts: the labor module's files
 */
class StorageFileController extends Controller
{
    private const OPEN = ['brand/', 'data/'];

    /** files whose opening is recorded (personal documents) */
    private const RECORDED = ['employee_files/', 'employer_files/', 'employer_documents/', 'delegate_documents/', 'delegate_photos/',
        'agent_documents/', 'importer_documents/', 'signatures/', 'sales_lead_employees/', 'sales_leads/', 'order_files/',
        'expense_claims/', 'financial_slips/', 'payment_channels/', 'proworker_contracts/', 'production_items/', 'finance_waivers/'];

    private const CUSTOMER = ['chat_attachments/', 'temp_uploads/', 'avatars/', 'group_avatars/'];

    private const LABOR = ['labor/', 'labor_', 'proworker_contract', 'company_logos/', 'company_signatures/', 'company_stamps/', 'chat_attachments/', 'avatars/', 'group_avatars/', 'temp_uploads/'];

    public function show(Request $request, string $path)
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        if ($path === '' || str_contains($path, "\0") || preg_match('#(^|/)\.\.?(/|$)#', $path)) {
            abort(404);
        }
        $root = realpath(storage_path('app/public'));
        $full = realpath($root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path));
        if (! $full || ! is_file($full) || ! str_starts_with($full, $root . DIRECTORY_SEPARATOR)) {
            abort(404);
        }
        // never hand out the folder's own config files
        if (in_array(strtolower(basename($full)), ['.htaccess', '.gitignore', 'web.config'], true)) {
            abort(404);
        }

        $open = $this->startsWith($path, self::OPEN) || ! config('filesystems.public_files_private', true) || $request->hasValidSignature();
        if (! $open) {
            $user = $this->user($request);
            if (! $user) {
                if (! $request->expectsJson() && in_array($request->headers->get('Sec-Fetch-Dest'), [null, 'document'], true)) {
                    return redirect()->guest(route('login'));
                }
                abort(403);
            }
            abort_unless($this->allowed($user, $path), 403);
            $this->record($request, $user, $path);
        }

        return response()->file($full, [
            'Cache-Control' => $open ? 'public, max-age=86400' : 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function user(Request $request)
    {
        if ($u = Auth::guard('web')->user()) {
            return $u;
        }
        // the mobile app (token in the Authorization header) — when Sanctum is installed
        if ($request->bearerToken() && config('auth.guards.sanctum')) {
            try {
                return Auth::guard('sanctum')->user();
            } catch (\Throwable $e) {
                return null;
            }
        }

        return null;
    }

    private function allowed($user, string $path): bool
    {
        if (! $user->roles()->exists()) {
            return false;
        }
        if ($user->hasAnyRole(['super-admin', 'admin', 'staff'])) {
            return true;
        }
        if ($user->hasAnyRole(['labor-accounting', 'labor-shareholder', 'labor-team', 'labor-member'])) {
            return $this->startsWith($path, self::LABOR);
        }
        $customer = $user->hasRole('employer') && ! $user->hasRole('caretaker');

        // files kept under an employer / job id
        if (preg_match('#^(employee_files|employer_files)/(\d+)/#', $path, $m)) {
            return TenantGuard::employerVisible((int) $m[2]);
        }
        if (preg_match('#^order_files/(\d+)/#', $path, $m)) {
            $order = ProductionOrder::query()->find((int) $m[1]);

            return $order && $order->employer_id && TenantGuard::employerVisible($order->employer_id);
        }
        // an employer's documents / signatures (no id in the address): find whose they are
        if ($this->startsWith($path, ['employer_documents/', 'signatures/employers/'])) {
            $owner = Employer::withoutGlobalScopes()->where(function ($q) use ($path) {
                foreach (['employer_doc_company', 'employer_doc_lease', 'employer_doc_construction', 'employer_doc_other_1', 'employer_doc_other_2',
                    'employer_doc_other_3', 'signature_1_path', 'signature_2_path', 'employer_stamp_path'] as $col) {
                    if (Schema::hasColumn('employers', $col)) {
                        $q->orWhere($col, $path);
                    }
                }
            })->value('id');

            return $owner !== null && TenantGuard::employerVisible($owner);
        }
        if ($customer) {
            return $this->startsWith($path, self::CUSTOMER);
        }

        return true; // caretaker: the rest of the office's files
    }

    private function record(Request $request, $user, string $path): void
    {
        if (! $this->startsWith($path, self::RECORDED)) {
            return;
        }
        try {
            static $ready = null;
            $ready ??= Schema::hasTable('file_access_logs');
            if (! $ready) {
                return;
            }
            $now = now();
            $key = ['user_id' => $user->id, 'path' => mb_substr($path, 0, 500), 'day' => $now->toDateString()];
            $updated = DB::table('file_access_logs')->where($key)->update(['hits' => DB::raw('hits + 1'), 'last_at' => $now]);
            if (! $updated) {
                DB::table('file_access_logs')->insertOrIgnore($key + [
                    'hits' => 1, 'ip' => $request->ip(), 'how' => mb_substr((string) ($request->headers->get('Sec-Fetch-Dest') ?: 'direct'), 0, 20),
                    'first_at' => $now, 'last_at' => $now,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('file access log failed: ' . $e->getMessage());
        }
    }

    private function startsWith(string $path, array $prefixes): bool
    {
        foreach ($prefixes as $p) {
            if (str_starts_with($path, $p)) {
                return true;
            }
        }

        return false;
    }
}
