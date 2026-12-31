<?php

declare(strict_types=1);

namespace App\Actions\Book;

use App\Models\Book;
use App\Models\Version;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class GetBooksAction
{
    /**
     * Get all books for a specific version with their chapters.
     *
     * @return Collection<int, Book>
     */
    public function execute(Version $version): Collection
    {
        $cacheKey = "versions:{$version->id}:books";

        $ttl = $version->cache_ttl
            ? now()->addSeconds($version->cache_ttl)
            : null;

        return Cache::remember($cacheKey, $ttl, function () use ($version) {
            return $version->books()
                ->with([
                    'chapters' => function (HasMany $query) {
                        $query->withCount('verses')
                            ->orderBy('number');
                    },
                ])
                ->orderBy('order')
                ->get();
        });
    }
}
