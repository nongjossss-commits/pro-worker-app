<?php

namespace App\Services\AiAssistant;

use App\Models\AiDocJob;
use App\Models\AiUpdateJob;
use App\Models\Employer;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * ฮับเอกสาร AI (2026-12-09) — คิวงานร่วมของทีม
 *  - เห็นได้: ทุกคนที่มีสิทธิ์ "ใช้ผู้ช่วย AI" + สิทธิ์ของงานนั้น (สร้างลูกจ้าง / แก้ลูกจ้าง)
 *    และเห็นเฉพาะนายจ้างที่ตัวเองดูแลได้ตามสิทธิ์เดิมของโปรแกรม (ชุดที่ยังไม่เลือกนายจ้าง = เห็นได้)
 *  - ไม่บังคับคนส่ง/คนอนุมัติเป็นคนละคน — แค่บันทึกว่าใครนำเข้า และใครอนุมัติแต่ละคน
 */
class DocsHub
{
    public static function canCreate(User $u): bool
    {
        return $u->can('use-ai-assistant') && $u->can('create-employees');
    }

    public static function canUpdate(User $u): bool
    {
        return $u->can('use-ai-assistant') && $u->can('edit-employees');
    }

    /** นายจ้างที่ผู้ใช้มองเห็น (ผ่าน scope เดิมของโปรแกรม) */
    private static function employerIds(): array
    {
        return Employer::query()->pluck('id')->all();
    }

    public static function canSeeEmployer(?int $employerId): bool
    {
        return $employerId === null || in_array($employerId, self::employerIds(), true);
    }

    public static function docJobs(User $u): Collection
    {
        if (! self::canCreate($u)) {
            return collect();
        }
        $ids = self::employerIds();

        return AiDocJob::with(['user:id,name', 'employer:id,employerNameTh,employerNameEn', 'closer:id,name'])
            ->where('purpose', 'create')
            ->where(fn ($q) => $q->whereNull('employer_id')->orWhereIn('employer_id', $ids))
            ->latest('id')->limit(300)->get();
    }

    public static function updateJobs(User $u): Collection
    {
        if (! self::canUpdate($u)) {
            return collect();
        }

        return AiUpdateJob::with(['user:id,name', 'employer:id,employerNameTh,employerNameEn', 'applier:id,name', 'docJob:id,status'])
            ->where(fn ($q) => $q->whereNull('employer_id')->orWhereIn('employer_id', self::employerIds()))
            ->latest('id')->limit(300)->get();
    }

    public static function updatePending(AiUpdateJob $j): bool
    {
        return in_array($j->status, ['mapping', 'planned'], true)
            || ($j->status === 'queued' && optional($j->docJob)->status === 'done');
    }

    /** จำนวนงานที่รอคนตรวจ/อนุมัติ (ตัวเลขแจ้งเตือน) — เก็บไว้ 30 วินาทีต่อคน */
    public static function pendingCount(User $u): int
    {
        return Cache::remember('ai-docs-hub-pending:'.$u->id, 30, function () use ($u) {
            return self::docJobs($u)->filter->isPending()->count()
                + self::updateJobs($u)->filter(fn ($j) => self::updatePending($j))->count();
        });
    }

    public static function forget(): void
    {
        // ตัวเลขของทุกคนหมดอายุเองใน 30 วินาที — ของคนที่เพิ่งทำงานล้างทันที
        if ($u = auth()->user()) {
            Cache::forget('ai-docs-hub-pending:'.$u->id);
        }
    }
}
