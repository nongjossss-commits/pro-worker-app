<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A phone that receives the mobile app's push notifications (Expo push token). */
class PushToken extends Model
{
    protected $fillable = ['user_id', 'token', 'platform', 'last_sent_at'];

    protected $casts = ['last_sent_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
