<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** การอนุมัติของแต่ละคน (กล่องอนุมัติผู้บริหาร 2026-12-21) — งานหนึ่งต้องได้กี่คนตาม ApprovalInbox::required() */
class ApprovalVote extends Model
{
    protected $fillable = ['approvable_type', 'approvable_id', 'user_id', 'method', 'signer_name', 'note'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
