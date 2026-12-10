<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** สิ่งที่ AI สงสัยจากการสังเกตการใช้งาน — ดู migration create_ai_learning_tables */
class AiQuestion extends Model
{
    protected $fillable = ['kind', 'fingerprint', 'title', 'body', 'evidence', 'seen_count', 'status', 'answer', 'answered_by', 'answered_at', 'last_seen_at'];

    protected $casts = ['evidence' => 'array', 'answered_at' => 'datetime', 'last_seen_at' => 'datetime'];

    public function answerer()
    {
        return $this->belongsTo(User::class, 'answered_by');
    }
}
