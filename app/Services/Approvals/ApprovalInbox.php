<?php

namespace App\Services\Approvals;

use App\Models\ApprovalVote;
use App\Models\SuperAdminSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * กล่องอนุมัติของผู้บริหาร (2026-12-21 เจ้าของ)
 *
 * รวมงานที่รออนุมัติทุกประเภทไว้ที่เดียว แสดงเฉพาะคนที่มีสิทธิ์อนุมัติประเภทนั้น
 * ตอนนี้มี "ใบเบิก" อย่างเดียว — ประเภทใหม่เพิ่มที่ TYPES (class ที่ implements ApprovalType)
 * งานที่มีคนอื่นอนุมัติครบแล้ว (เช่น ฝ่ายการเงินกดเอง) หายจากกล่องเอง เพราะไม่อยู่ในสถานะรออนุมัติแล้ว
 * ต้องอนุมัติกี่คน: Super Admin ตั้งต่อประเภท (ค่าเริ่มต้น 1 คน = เหมือนเดิม) — เก็บแต่ละการอนุมัติไว้ที่ approval_votes
 */
class ApprovalInbox
{
    public const TYPES = [
        'expense_claim' => ExpenseClaimApprovals::class,
    ];

    public const POLICY_KEY = 'approval_policy';

    public const MAX_REQUIRED = 3;

    /** @return array<string, ApprovalType> */
    public static function types(): array
    {
        return array_map(fn ($c) => app($c), self::TYPES);
    }

    /** ประเภทที่คนนี้อนุมัติได้ */
    public static function forUser(User $u): array
    {
        return array_filter(self::types(), fn (ApprovalType $t) => $u->can($t->permission()));
    }

    public static function canApproveAny(?User $u): bool
    {
        return $u !== null && self::forUser($u) !== [];
    }

    /** จำนวนงานที่รอคนนี้อนุมัติ (ป้ายตัวเลขบนแถบด้านบน) — เก็บไว้ 30 วินาที */
    public static function count(User $u): int
    {
        $ver = (int) Cache::get('approval-inbox-ver', 0);

        return (int) Cache::remember('approval-inbox-count:'.$ver.':'.$u->id, 30, fn () => array_sum(array_map(fn (ApprovalType $t) => $t->count($u), self::forUser($u))));
    }

    public static function forget(): void
    {
        // ตัวเลขของทุกคนเปลี่ยน — เปลี่ยนเลขรุ่น แล้วตัวเลขเก่าของทุกคนก็ไม่ถูกใช้อีก
        Cache::forever('approval-inbox-ver', (int) Cache::get('approval-inbox-ver', 0) + 1);
    }

    /** เปิดกล่องได้ไหม: ผู้มีสิทธิ์อนุมัติ หรือฝ่ายบัญชีที่รับแจ้ง (2026-12-23) */
    public static function canOpen(?User $u): bool
    {
        return self::canApproveAny($u) || FinanceFollowUp::canReceive($u) || ClaimReview::count($u) > 0;
    }

    /** ตัวเลขบนปุ่มด้านบน = รออนุมัติ + รอบัญชีตรวจ */
    public static function total(User $u): int
    {
        return (self::canApproveAny($u) ? self::count($u) : 0) + FinanceFollowUp::count($u) + ClaimReview::count($u);
    }

    /** ต้องอนุมัติกี่คนสำหรับประเภทนี้ (1–3) */
    public static function required(string $type): int
    {
        $n = (int) (self::policy()[$type] ?? 1);

        return max(1, min(self::MAX_REQUIRED, $n));
    }

    public static function policy(): array
    {
        $raw = SuperAdminSetting::where('key', self::POLICY_KEY)->value('value');

        return is_string($raw) ? (json_decode($raw, true) ?: []) : [];
    }

    public static function savePolicy(array $policy): void
    {
        $clean = [];
        foreach (self::TYPES as $k => $c) {
            $clean[$k] = max(1, min(self::MAX_REQUIRED, (int) ($policy[$k] ?? 1)));
        }
        SuperAdminSetting::updateOrCreate(['key' => self::POLICY_KEY], ['value' => json_encode($clean), 'is_visible' => true]);
        Cache::forget(\App\Services\SuperAdminService::CACHE_KEY);
    }

    public static function votes(string $type, int $id)
    {
        return ApprovalVote::with('user:id,name')->where('approvable_type', $type)->where('approvable_id', $id)->orderBy('id')->get();
    }

    public static function clearVotes(string $type, int $id): void
    {
        ApprovalVote::where('approvable_type', $type)->where('approvable_id', $id)->delete();
    }
}
