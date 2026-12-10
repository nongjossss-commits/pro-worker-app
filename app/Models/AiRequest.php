<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** คำถามหนึ่งข้อที่พนักงานถามผู้ช่วย AI (ดู AiAssistantController / AiHubController) */
class AiRequest extends Model
{
    protected $fillable = ['user_id', 'message', 'status', 'reply', 'data', 'error', 'claimed_at', 'finished_at'];

    protected $casts = ['data' => 'array', 'claimed_at' => 'datetime', 'finished_at' => 'datetime'];

    /** งานที่ค้างเกินเวลานี้ถือว่าเครื่อง AI หลุดไประหว่างทำ */
    public const WORK_TIMEOUT_MINUTES = 10; // ค้นเว็บอาจใช้ 3–5 นาที

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function toClient(): array
    {
        return [
            'id' => $this->id,
            'message' => $this->message,
            'status' => $this->status,
            'reply' => $this->reply,
            'data' => $this->data,
            'error' => $this->error,
            'at' => $this->created_at?->format('d/m H:i'),
        ];
    }
}
