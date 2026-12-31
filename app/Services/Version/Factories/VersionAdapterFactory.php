<?php

declare(strict_types=1);

namespace App\Services\Version\Factories;

use App\Exceptions\Version\VersionImportException;
use App\Services\Version\Adapters\JsonThiagoBodrukAdapter;
use App\Services\Version\Adapters\JsonYouVersionAdapter;
use App\Services\Version\Adapters\UsfmAdapter;
use App\Services\Version\Interfaces\VersionAdapterInterface;

class VersionAdapterFactory
{
    /** @var array<string, class-string<VersionAdapterInterface>> */
    private static array $adapters = [
        'json_thiago_bodruk' => JsonThiagoBodrukAdapter::class,
        'json_youversion' => JsonYouVersionAdapter::class,
        'usfm' => UsfmAdapter::class,
    ];

    public static function make(string $name): VersionAdapterInterface
    {
        $adapterClass = self::$adapters[$name] ?? null;

        if (! $adapterClass) {
            throw new VersionImportException('adapter_not_found', "Adapter for name '{$name}' not found");
        }

        return app($adapterClass);
    }

    /**
     * @return list<string>
     */
    public static function getAvailableAdapterNames(): array
    {
        return array_keys(self::$adapters);
    }
}
