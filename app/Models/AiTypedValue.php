<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** ค่าที่คนเคยพิมพ์ในช่องของการ์ดร่าง AI — ให้เลือกซ้ำได้ (ดู App\Services\AiAssistant\AiTypedMemory) */
class AiTypedValue extends Model
{
    protected $fillable = ['field', 'value', 'uses', 'last_used_at', 'last_user_id'];

    protected $casts = ['last_used_at' => 'datetime'];
}
