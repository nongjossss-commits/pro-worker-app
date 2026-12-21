<?php

namespace App\Services\Approvals;

use App\Models\User;
use Illuminate\Support\Collection;

/** งานประเภทหนึ่งที่ต้องรออนุมัติ (ดู ApprovalInbox::TYPES) */
interface ApprovalType
{
    public function key(): string;

    public function label(): string;

    /** สิทธิ์ที่ต้องมีถึงจะอนุมัติได้ */
    public function permission(): string;

    /** จำนวนงานที่รอคนนี้อนุมัติ */
    public function count(User $u): int;

    /** รายการที่รอคนนี้อนุมัติ (ตามตัวกรอง) — แถวละงาน พร้อมรายละเอียดให้ดูในกล่อง */
    public function pending(User $u, array $filters = []): Collection;

    /** ตัวเลือกของตัวกรอง [employers => [id => name], works => [key => label]] */
    public function filterOptions(User $u): array;

    /** กดอนุมัติจากกล่อง → ข้อความผล */
    public function approve(User $u, int $id): string;
}
