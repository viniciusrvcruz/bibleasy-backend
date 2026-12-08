<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VersionTextSourceEnum;
use Database\Factories\VersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * @property VersionTextSourceEnum|null $text_source
 */
class Version extends Model
{
    /** @use HasFactory<VersionFactory> */
    use HasFactory;

    protected $fillable = [
        'abbreviation',
        'name',
        'language',
        'copyright',
        'external_version_id',
        'text_source',
        'cache_ttl',
    ];

    protected function casts(): array
    {
        return [
            'text_source' => VersionTextSourceEnum::class,
            'cache_ttl' => 'integer',
        ];
    }

    /**
     * @return HasMany<Book, $this>
     */
    public function books(): HasMany
    {
        return $this->hasMany(Book::class);
    }

    /**
     * @return HasManyThrough<Chapter, Book, $this>
     */
    public function chapters(): HasManyThrough
    {
        return $this->hasManyThrough(Chapter::class, Book::class);
    }
}
