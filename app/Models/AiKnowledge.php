<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** สมุดความรู้ที่คนยืนยันแล้ว — AI ตอบคำถามอ่านทุกครั้ง */
class AiKnowledge extends Model
{
    protected $table = 'ai_knowledge';

    protected $fillable = ['topic', 'rule', 'source', 'ai_question_id', 'created_by', 'active'];

    protected $casts = ['active' => 'boolean'];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function question()
    {
        return $this->belongsTo(AiQuestion::class, 'ai_question_id');
    }

    /** บรรทัดความรู้สำหรับใส่ในคำสั่งของ AI (ใหม่สุดก่อน จำกัดความยาว) */
    public static function forPrompt(int $limit = 40): array
    {
        return static::where('active', true)->latest('id')->limit($limit)->get()
            ->map(fn ($k) => ($k->topic ? $k->topic.': ' : '').\Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $k->rule), 300))->values()->all();
    }
}
