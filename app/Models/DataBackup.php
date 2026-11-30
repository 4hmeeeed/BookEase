<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One downloaded backup (the file itself is not kept on the server). */
class DataBackup extends Model
{
    /** After this many days without a backup, the owner overview asks for one. */
    public const OVERDUE_DAYS = 7;

    protected $fillable = ['user_id', 'size_bytes', 'files_count'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'files_count' => 'integer'];
    }

    /** "840 KB", "3.2 MB" (no intl extension needed, which free hosting may lack). */
    public function sizeForHumans(): string
    {
        return $this->size_bytes >= 1048576
            ? number_format($this->size_bytes / 1048576, 1).' MB'
            : max(1, (int) round($this->size_bytes / 1024)).' KB';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
