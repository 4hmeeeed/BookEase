<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * One house rule the owner entered, e.g. "Extra person: ₱100 per head".
 * Active rules are given to the chatbot word for word (plain text).
 */
class ResortPolicy extends Model
{
    public const TITLE_MAX = 120;

    public const BODY_MAX = 500;

    protected $fillable = ['title', 'body', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @param  Builder<ResortPolicy>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<ResortPolicy>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }
}
