<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * End "dual-listing" (employee_renewal_links) — owner's decision, 2026-12-09.
 *
 * An employee in Registration Resolution could also be listed in a Renewal
 * tab through a link row while their own status stayed in Registration. That
 * caused missing pink badges / calendar entries, and the owner says the two
 * menus need no link. New links are no longer made (EmployeeObserver,
 * RenewalController); this moves the existing ones over by the same rule:
 *
 *  • finished in Registration (registration_completed) and still pending or
 *    finished in the Renewal tab → becomes a normal employee of that Renewal
 *    tab (status + resolution_tab_id from the link). Steps, appointments,
 *    request numbers and teams are already stored per tab, so they carry over.
 *  • still in progress / cancelled in Registration, or cancelled in the
 *    Renewal tab → stays in Registration only and leaves the Renewal tab.
 *    Their per-tab Renewal data is kept in the database (not deleted).
 *
 * Every link row is written to storage/app/backups/ before the rows are
 * removed, so the old state can be put back by hand if ever needed.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 2026-12-18 เจ้าของ: ยกเลิกการเลิกแสดงคู่ — สองเมนูเป็นงานคนละส่วน คนเดียวกันอยู่ทั้งสองเมนูได้
        // ที่ไหนยังไม่ได้รัน migration นี้ → ไม่ทำอะไร (ไม่เอาใครออกจากมติต่ออายุ)
        // ที่ไหนรันไปแล้ว → คืนด้วย php artisan renewal:restore-dual-links (ดู RestoreDualListedRenewal)
        if (! config('app.run_end_dual_listing', false)) {
            return;
        }
        $links = DB::table('employee_renewal_links')->orderBy('id')->get();
        if ($links->isEmpty()) {
            return;
        }

        $file = 'backups/employee_renewal_links_' . now()->format('Ymd_His') . '.json';
        Storage::disk('local')->put($file, $links->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $moved = 0;
        DB::transaction(function () use ($links, &$moved) {
            foreach ($links->groupBy('employee_id') as $employeeId => $rows) {
                $employee = DB::table('employees')->where('id', $employeeId)->first(['id', 'status']);
                if (! $employee || $employee->status !== 'registration_completed') {
                    continue;
                }
                // Pending in a Renewal tab first, then finished; newest link wins.
                $link = $rows->where('status', 'renewal_pending')->sortByDesc('id')->first()
                    ?? $rows->where('status', 'renewal_completed')->sortByDesc('id')->first();
                if (! $link) {
                    continue;
                }

                $update = ['status' => $link->status, 'resolution_tab_id' => $link->resolution_tab_id];
                if ($link->status === 'renewal_completed') {
                    $update['resolution_completed_at'] = $link->resolution_completed_at;
                    $update['resolution_settings_applied'] = (bool) $link->resolution_settings_applied;
                }
                DB::table('employees')->where('id', $employeeId)->update($update);
                $moved++;
            }

            DB::table('employee_renewal_links')->delete();
        });

        Log::info("end_dual_listed_renewal_links: {$links->count()} link(s) ended, {$moved} employee(s) moved into their Renewal tab; backup {$file}");
    }

    public function down(): void
    {
        // One-way data change — restore from the JSON backup in storage/app/backups/ by hand if needed.
    }
};
