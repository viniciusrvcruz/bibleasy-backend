<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\VerseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Verse extends Model
{
    /** @use HasFactory<VerseFactory> */
    use HasFactory;

    protected $fillable = ['chapter_id', 'number', 'text'];

    /**
     * @return BelongsTo<Chapter, $this>
     */
    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    /**
     * @return HasMany<VerseReference, $this>
     */
    public function references(): HasMany
    {
        return $this->hasMany(VerseReference::class);
    }
}
