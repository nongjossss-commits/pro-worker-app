<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** บทเรียนช่องข้อมูลจากคน: ช่องไหน อยู่หลังคำไหน ในเอกสารแบบไหน รูปแบบอะไร (ไม่เก็บค่าจริง) — ดู AiFieldLearn */
class AiFieldLesson extends Model
{
    protected $fillable = ['field', 'doc_type', 'before', 'shape', 'user_id', 'ai_doc_job_id'];

    public const SEND_LIMIT = 500;

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
