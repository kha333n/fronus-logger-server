<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A phone's Firebase Cloud Messaging registration token. */
class PushToken extends Model
{
    protected $fillable = ['user_id', 'token', 'platform'];

    protected $hidden = ['token'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
