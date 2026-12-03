<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The owner or a staff member answering a guest's chat in person. */
class ChatHandover extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'last_staff_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }
}
