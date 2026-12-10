<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\NotificationController as WebNotificationController;
use App\Models\Notification;
use App\Models\NotificationSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Expiry notifications for the mobile app (passport, visa, work permit,
 * 90-day report ...). Extends the website controller and reuses its
 * getFilteredQuery() — same tabs, same order (earliest due first), same
 * employer scoping and the same search fields — so the app never shows a
 * different list than the website. Read only.
 */
class NotificationController extends WebNotificationController
{
    /** Same tabs/titles as the website (NotificationController::index). */
    public const TABS = [
        'ninety_day_report' => 'รายงานตัว 90 วัน',
        'passport_expiry' => 'Passport',
        'work_permit_mou' => 'ใบอนุญาตทำงาน (MOU)',
        'visa_expiry' => 'วีซ่า',
        'ci_renewal' => 'ต่ออายุ CI',
        'resolution_renewal' => 'ต่ออายุมติ',
        'new_registration_renewal' => 'มติขึ้นทะเบียนใหม่',
        'employer_document_expiry' => 'เอกสารนายจ้าง',
        'employee_insurance_expiry' => 'ประกันลูกจ้าง',
        'pink_card_missing' => 'บัตรชมพู',
        'residence_permit_missing' => 'แจ้งที่พักอาศัย',
    ];

    public function summary(Request $request): JsonResponse
    {
        $settings = NotificationSetting::all()->keyBy('notification_type');
        $tabs = [];
        foreach (self::TABS as $type => $title) {
            $setting = $settings->get($type);
            if ($setting && ! $setting->is_enabled) {
                continue;
            }
            $tabs[] = [
                'type' => $type,
                'title' => $title,
                'count' => (clone $this->getFilteredQuery($request, $type, true))->count(),
            ];
        }

        return response()->json(['tabs' => $tabs]);
    }

    public function index(Request $request): JsonResponse
    {
        $type = (string) $request->input('type');
        abort_unless(array_key_exists($type, self::TABS), 404);

        $page = $this->getFilteredQuery($request, $type, true)->paginate(min(max((int) $request->input('per_page', 25), 1), 50));

        return response()->json([
            'data' => collect($page->items())->map(fn (Notification $n) => [
                'id' => $n->id,
                'type' => $n->type,
                'message' => $n->message,
                'due_date' => $n->due_date?->toDateString(),
                'days_remaining' => $n->due_date ? $n->days_remaining : null,
                'employee' => $n->employee ? [
                    'id' => $n->employee->id,
                    'name' => trim($n->employee->employeeNameEn ?: $n->employee->employeeNameTh),
                    'photo_url' => $n->employee->employeePhoto ? asset('storage/'.$n->employee->employeePhoto) : null,
                ] : null,
                'employer' => ($n->employer ?? $n->employee?->employer) ? [
                    'id' => ($n->employer ?? $n->employee->employer)->id,
                    'name' => ($n->employer ?? $n->employee->employer)->employerNameTh,
                ] : null,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
