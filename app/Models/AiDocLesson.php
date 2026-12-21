<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** บทเรียนจากคน: หน้าที่มีลายนิ้วมือแบบนี้ คนจัดไว้ช่องไหน (ดู AiDocController::confirm) */
class AiDocLesson extends Model
{
    protected $fillable = ['sig', 'slot', 'from_slot', 'ai_type', 'words', 'user_id', 'ai_doc_job_id'];

    /** ส่งให้เครื่อง AI ล่าสุดไม่เกินเท่านี้ */
    public const SEND_LIMIT = 1000;
}
