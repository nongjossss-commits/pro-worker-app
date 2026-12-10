<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** ผู้ช่วย AI — งานอัปเดตลูกจ้างเดิม (Excel / ใบเสร็จเข้าการ์ดงาน) — ดู migration create_ai_update_jobs_table */
class AiUpdateJob extends Model
{
    protected $fillable = ['user_id', 'employer_id', 'kind', 'status', 'file_name', 'file_path', 'ai_doc_job_id', 'options', 'mapping', 'plan', 'result', 'applied_at', 'applied_by'];

    protected $casts = ['options' => 'array', 'mapping' => 'array', 'plan' => 'array', 'result' => 'array', 'applied_at' => 'datetime'];

    public function employer()
    {
        return $this->belongsTo(Employer::class);
    }

    public function docJob()
    {
        return $this->belongsTo(AiDocJob::class, 'ai_doc_job_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function applier()
    {
        return $this->belongsTo(User::class, 'applied_by');
    }
}
