<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** แบบไฟล์ Excel ของนายจ้าง: หัวคอลัมน์ชุดเดิม → ใช้การจับคู่คอลัมน์ที่คนยืนยันไว้ครั้งก่อน */
class AiSheetTemplate extends Model
{
    protected $fillable = ['employer_id', 'signature', 'mapping', 'user_id'];

    protected $casts = ['mapping' => 'array'];

    public static function signatureOf(array $headers): string
    {
        return hash('sha256', implode('|', array_map(fn ($h) => mb_strtolower(trim((string) $h)), $headers)));
    }
}
