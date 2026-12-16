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
    protected $fillable = ['user_id', 'status', 'task', 'upscale', 'options', 'info', 'error', 'device', 'claimed_at', 'finished_at'];

    protected $casts = ['claimed_at' => 'datetime', 'finished_at' => 'datetime', 'options' => 'array', 'info' => 'array'];

    /** enhance = ซ่อมหน้าให้ชัด · cutout = ตัดพื้นหลัง (ได้ PNG โปร่งใส) · idphoto = จัดวางเป็นรูปติดบัตร (2026-12-16) */
    public const TASKS = ['enhance', 'cutout', 'idphoto'];

    /** ขนาดรูปที่ส่งให้เครื่อง AI (ด้านยาวสุด) — ซ่อมหน้าไม่ต้องใหญ่ · ตัดพื้นหลัง/จัดรูปต้องเห็นขอบละเอียด */
    public function maxSide(): int
    {
        return $this->task === 'enhance' ? 800 : 1600;
    }

    /** ชนิดไฟล์ผลลัพธ์ดูจากหัวไฟล์ (cutout = PNG โปร่งใส, อื่นๆ = JPEG) */
    public static function mimeOf(string $bytes): ?string
    {
        if (str_starts_with($bytes, "\xFF\xD8")) {
            return 'image/jpeg';
        }
        if (str_starts_with($bytes, "\x89PNG")) {
            return 'image/png';
        }

        return null;
    }

    public const DISK = 'local';

    /** รับงานแล้วต้องเสร็จใน 7 นาที (ปกติไม่กี่วินาที · งานแรกที่ต้องโหลด AI แก้ภาพรุ่นใหม่อาจ 1-3 นาที) */
    public const WORK_TIMEOUT_MINUTES = 7;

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
