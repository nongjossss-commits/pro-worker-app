<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * ปุ่ม AI Enhance รูปพนักงาน (2026-12-10) — งานหนึ่งรูป ส่งให้การ์ดจอของเครื่อง AI ในออฟฟิศ (AI Team Hub) ทำ
 * ไฟล์อยู่ที่ ai-image-jobs/{id}/in.jpg และ out.jpg · ลบทิ้งเมื่อคนรับผลไปแล้ว / งานเก่ากว่า 1 วัน
 */
class AiImageJob extends Model
{
    protected $fillable = ['user_id', 'status', 'upscale', 'error', 'device', 'claimed_at', 'finished_at'];

    protected $casts = ['claimed_at' => 'datetime', 'finished_at' => 'datetime'];

    public const DISK = 'local';

    /** รับงานแล้วต้องเสร็จใน 3 นาที (ปกติไม่กี่วินาที) */
    public const WORK_TIMEOUT_MINUTES = 3;

    /** อยู่ในคิวนานเกินนี้ (วินาที) โดยไม่มีเครื่องมารับ → หน้าเว็บกลับไปใช้วิธีเดิม */
    public const QUEUE_WAIT_SECONDS = 120;

    public function dir(string $sub = ''): string
    {
        return 'ai-image-jobs/'.$this->id.($sub !== '' ? '/'.$sub : '');
    }

    public function removeFiles(): void
    {
        Storage::disk(self::DISK)->deleteDirectory($this->dir());
    }

    /** ลบงานเก่า (ไฟล์รูปลูกจ้างไม่ค้างในเซิร์ฟเวอร์) */
    public static function prune(): void
    {
        self::where('created_at', '<', now()->subDay())->get()->each(function (self $j) {
            $j->removeFiles();
            $j->delete();
        });
    }
}
