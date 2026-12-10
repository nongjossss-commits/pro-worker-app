<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** แชทรับไฟล์ — ดู migration create_ai_chat_intakes_table */
class AiChatIntake extends Model
{
    protected $fillable = ['user_id', 'command', 'files', 'state', 'status', 'result'];

    protected $casts = ['files' => 'array', 'state' => 'array', 'result' => 'array'];

    public const DISK = 'local';

    public function dir(): string
    {
        return 'ai-intake/'.$this->id;
    }
}
