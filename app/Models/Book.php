<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BookAbbreviationEnum;
use Database\Factories\BookFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property BookAbbreviationEnum $abbreviation
 */
class Book extends Model
{
    /** @use HasFactory<BookFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['version_id', 'name', 'abbreviation', 'order'];

    protected function casts(): array
    {
        return [
            'abbreviation' => BookAbbreviationEnum::class,
        ];
    }

    /**
     * @return BelongsTo<Version, $this>
     */
    public function version(): BelongsTo
    {
        return $this->belongsTo(Version::class);
    }

    /**
     * @return HasMany<Chapter, $this>
     */
    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class);
    }
}
