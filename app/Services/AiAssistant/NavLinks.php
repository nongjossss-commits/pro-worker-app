<?php

namespace App\Services\AiAssistant;

use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Middleware\ConfineToLaborModule;
use App\Models\Employee;
use App\Models\ProductionItem;
use App\Models\User;
use App\Services\SuperAdminService;
use Illuminate\Support\Facades\Route;

/**
 * ลิงก์พาไปเมนู (2026-12-17 เจ้าของ): ผู้ช่วย AI รู้ว่าผู้ถามเข้าเมนูไหนได้ แล้วตอบพร้อมปุ่มพาไป
 * และ "ลูกจ้างคนนี้อยู่ในงานไหนบ้าง" → ปุ่มไปหน้าลูกจ้าง / การ์ด Workflow / Pre-Production / แท็บมติ ที่มีชื่อเขาอยู่
 * · ใช้กติกาเดียวกับแถบเมนูของเว็บ (MenuController::definitions + การซ่อนเมนูของ Super Admin) — เห็นเฉพาะที่มีสิทธิ์
 * · ลิงก์เป็นที่อยู่เต็มของเว็บนี้เท่านั้น (ห้ามรับลิงก์จากที่อื่น: isOwnUrl)
 */
class NavLinks
{
    /** เมนู → หน้าเว็บ (แถบเมนูซ้าย) */
    private const ROUTES = [
        'dashboard' => 'dashboard', 'notifications' => 'notifications.index', 'incomplete' => 'admin.incomplete_employees.index',
        'duplicates' => 'admin.duplicate-records.index', 'attachment_sizes' => 'admin.attachment-sizes.index', 'logs' => 'admin.activity-logs.index',
        'employers' => 'employers.index', 'employees' => 'employees.index', 'history' => 'employees.history', 'groups' => 'groups.index',
        'importers' => 'importers.index', 'agents' => 'agents.index', 'delegates' => 'delegates.index',
        'preproduction' => 'production.index', 'workflow' => 'workflow.index', 'registration' => 'production.registration.redirect',
        'renewal' => 'production.renewal.redirect', 'finance' => 'finance.index', 'finance_books' => 'finance.books.index',
        'wht_inbox' => 'finance.wht_inbox', 'bank_accounts' => 'finance.bank-accounts.index', 'expense_categories' => 'finance.expense-categories.index',
        'financial_profiles' => 'finance.profiles.builder', 'sales' => 'sales.index', 'users' => 'admin.users.index',
        'pdf_templates' => 'admin.pdf-templates.index', 'trash' => 'admin.trash.index', 'super_admin' => 'super-admin.settings.index',
    ];

    /** เมนูที่ผู้ใช้คนนี้เปิดได้ → [[group, title, url, locked]] */
    public static function menus(User $u): array
    {
        $groups = MenuController::GROUPS;
        $sa = app(SuperAdminService::class);
        $out = [];
        if (! $u->hasAnyRole(ConfineToLaborModule::LABOR_ROLES)) {
            foreach (MenuController::definitions() as $name => [$key, $allowed, $group]) {
                $route = self::ROUTES[$name] ?? null;
                if (! $route || ! Route::has($route) || ! $allowed($u) || ($key && ! $sa->isVisible($key))) {
                    continue;
                }
                $out[] = ['group' => $group ? __($groups[$group] ?? $group) : '', 'title' => __(MenuController::TITLES[$name] ?? $name),
                    'url' => route($route), 'locked' => $key && $sa->hasPassword($key)];
            }
        }
        if (Route::has('ai-learning.index') && $u->can('use-ai-assistant') && $u->can('edit-employees')) {
            $out[] = ['group' => '', 'title' => __('The AI wants to ask'), 'url' => route('ai-learning.index'), 'locked' => false];
        }

        return $out;
    }

    /**
     * ลูกจ้างที่ตรงคำค้น (สูงสุด 5 คน) แต่ละคนอยู่ในงาน/เมนูไหน พร้อมลิงก์
     * → [[name, employer, status, places: [[label, url, detail]]]]
     */
    public static function whereIs(User $u, string $q): array
    {
        if (! $u->can('view-employees')) {
            return [];
        }
        $emps = EmployeeQuery::build(['q' => $q, 'include_inactive' => true])->limit(5)->get();
        $staff = $u->hasRole(['super-admin', 'admin', 'staff', 'caretaker']);
        $out = [];
        foreach ($emps as $e) {
            $name = $e->employeeNameEn ?: $e->employeeNameTh;
            $places = [];
            // ชื่อซ้ำกันได้หลายคน → ใส่เลขพาสปอร์ตให้แยกออก
            $places[] = ['label' => __('Employee record').': '.$name.($e->employeePassport ? ' · '.$e->employeePassport : ''),
                'url' => route(Route::has('employees.edit') && $u->can('edit-employees') ? 'employees.edit' : 'employees.show', $e->id), 'detail' => EmployeeQuery::statusText($e)];
            if ($e->employer_id && $u->can('edit-employers') && Route::has('employers.edit')) {
                $places[] = ['label' => __('Employer').': '.($e->employer?->employerNameTh ?: $e->employer?->employerNameEn), 'url' => route('employers.edit', $e->employer_id), 'detail' => ''];
            }
            if ($staff) {
                // การ์ดงาน Workflow / Pre-Production ที่มีชื่อลูกจ้างคนนี้ (ยังไม่เสร็จ/ไม่ยกเลิก)
                $items = ProductionItem::query()->visibleToUser()->shownOnCard()->where('employee_id', $e->id)
                    ->whereNotIn('production_items.status', ['cancelled', 'completed'])
                    ->whereHas('order', fn ($o) => $o->whereNotIn('status', ['cancelled', 'completed']))
                    ->with(['order.workType:id,name,slug', 'order.employer:id,employerNameTh,employerNameEn', 'completedWorkTypeSteps:id,name,order'])->limit(10)->get();
                foreach ($items as $it) {
                    $pre = $it->order?->status === 'pre_production';
                    $top = $it->completedWorkTypeSteps->sortByDesc('order')->first();
                    $wt = $it->order?->workType;
                    $url = $pre ? route('production.index', ['employee_pick_id' => $e->id])
                        : route('workflow.index', array_filter(['tab' => $wt?->slug, 'employee_pick_id' => $e->id]));
                    $places[] = ['label' => ($pre ? 'Pre-Production' : 'Workflow').': '.($wt?->name ?: 'การ์ดงาน').' · '.($it->order?->employer?->employerNameTh ?: $it->order?->employer?->employerNameEn ?: ''), 'url' => $url,
                        'detail' => $top ? 'ขั้น '.$top->order.'. '.$top->name : 'ยังไม่เริ่ม'];
                }
                // แท็บมติลงทะเบียน / มติต่ออายุ ที่มีชื่อลูกจ้างคนนี้
                $tabs = [];
                if ($e->resolution_tab_id && preg_match('/^(registration|renewal)_(pending|completed|cancelled)$/', (string) $e->status, $m)) {
                    $tabs[] = [$e->resolution_tab_id, $m[1], $m[2]];
                }
                foreach ($e->renewalLinks()->get(['resolution_tab_id', 'status']) as $l) {
                    if (preg_match('/^renewal_(pending|completed|cancelled)$/', (string) $l->status, $m)) {
                        $tabs[] = [$l->resolution_tab_id, 'renewal', $m[1]];
                    }
                }
                $tabNames = \App\Models\ResolutionTab::whereIn('id', array_column($tabs, 0))->pluck('name', 'id');
                foreach ($tabs as [$tabId, $type, $st]) {
                    $route = "production.{$type}.operations";
                    if (! Route::has($route) || ! isset($tabNames[$tabId])) {
                        continue;
                    }
                    $places[] = ['label' => ($type === 'renewal' ? __('Renewal Resolution') : __('Registration Resolution')).': '.$tabNames[$tabId],
                        'url' => route($route, ['resolutionTab' => $tabId, 'employee_pick_id' => $e->id]),
                        'detail' => ['pending' => 'ยังไม่เสร็จ', 'completed' => 'เสร็จแล้ว', 'cancelled' => 'ยกเลิก'][$st]];
                }
            }
            $out[] = ['name' => $name, 'passport' => (string) $e->employeePassport, 'employer' => $e->employer?->employerNameTh ?: $e->employer?->employerNameEn,
                'status' => EmployeeQuery::statusText($e), 'places' => $places];
        }

        return $out;
    }

    /** ลิงก์ของเว็บนี้เท่านั้น (กัน AI/ใครแนบลิงก์ภายนอกมาในคำตอบ) */
    public static function isOwnUrl(string $url): bool
    {
        $base = rtrim((string) config('app.url'), '/');

        return $base !== '' && (str_starts_with($url, $base.'/') || $url === $base);
    }
}
