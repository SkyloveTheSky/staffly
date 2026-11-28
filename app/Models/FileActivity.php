<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileActivity extends Model
{
    protected $fillable = [
        'actor_type',
        'actor_id',
        'actor_name',
        'user_id',
        'path',
        'file_name',
        'area',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
