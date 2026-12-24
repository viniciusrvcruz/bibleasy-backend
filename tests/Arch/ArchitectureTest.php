<?php

declare(strict_types=1);

/*
 * Architecture rules that turn the conventions in AGENTS.md into checks.
 * When a rule fails, follow the convention instead of loosening the rule.
 */

use App\Exceptions\CustomException;
use App\Services\Chapter\Interfaces\ChapterSourceAdapterInterface;
use App\Services\VerseImage\Interfaces\VerseImageProviderInterface;
use App\Services\Version\Interfaces\VersionAdapterInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Resources\Json\JsonResource;

arch('php preset')->preset()->php();

arch('security preset')->preset()->security()
    // Seeders generate fake data, so non-cryptographic randomness is fine there.
    ->ignoring('Database\Seeders');

arch('laravel preset')->preset()->laravel()->ignoring([
    // OAuth redirect/callback and the support endpoint are not resource actions.
    'App\Http\Controllers\Auth',
    'App\Http\Controllers\SupportController',
    // Internal to the Api.Bible parser, not a domain enum.
    'App\Services\Chapter\Parsers\ApiBible\Enums\ItemTypeEnum',
]);

arch('every file declares strict types')
    ->expect(['App', 'Database'])
    ->toUseStrictTypes();

arch('env() is only read from config files')
    ->expect('env')
    ->not->toBeUsed();

arch('controllers stay thin')
    ->expect('App\Http\Controllers')
    ->not->toUse([
        'Illuminate\Support\Facades\DB',
        'Illuminate\Support\Facades\Cache',
        'Illuminate\Support\Facades\Http',
    ]);

arch('domain layers do not depend on the HTTP layer')
    ->expect(['App\Actions', 'App\Services', 'App\Models'])
    ->not->toUse('App\Http');

arch('models do not depend on services or actions')
    ->expect('App\Models')
    ->not->toUse(['App\Services', 'App\Actions']);

arch('external HTTP calls live in services')
    ->expect('Illuminate\Support\Facades\Http')
    ->toOnlyBeUsedIn('App\Services');

arch('actions expose a single execute method')
    ->expect('App\Actions')
    ->toBeClasses()
    ->toHaveSuffix('Action')
    ->toHaveMethod('execute');

arch('DTOs are immutable')
    ->expect([
        'App\Services\Chapter\DTOs',
        'App\Services\Support\DTOs',
        'App\Services\VerseImage\DTOs',
        'App\Services\Version\DTOs',
    ])
    ->toBeReadonly()
    ->toHaveSuffix('DTO');

arch('service contracts are interfaces')
    ->expect([
        'App\Services\Chapter\Interfaces',
        'App\Services\Support\Interfaces',
        'App\Services\VerseImage\Interfaces',
        'App\Services\Version\Interfaces',
    ])
    ->toBeInterfaces()
    ->toHaveSuffix('Interface');

arch('factories are named as such')
    ->expect([
        'App\Services\Chapter\Factories',
        'App\Services\Version\Factories',
    ])
    ->toHaveSuffix('Factory');

arch('validators are named as such')
    ->expect([
        'App\Services\Chapter\Validators',
        'App\Services\Version\Validators',
    ])
    ->toHaveSuffix('Validator');

arch('chapter source adapters implement the chapter contract')
    ->expect('App\Services\Chapter\Adapters')
    ->toImplement(ChapterSourceAdapterInterface::class)
    ->toHaveSuffix('Adapter');

arch('verse image adapters implement the provider contract')
    ->expect('App\Services\VerseImage\Adapters')
    ->toImplement(VerseImageProviderInterface::class)
    ->toHaveSuffix('Adapter');

// The Usfm sub-namespace holds parsing helpers used by UsfmAdapter, not adapters.
arch('version import adapters implement the import contract')
    ->expect('App\Services\Version\Adapters')
    ->toImplement(VersionAdapterInterface::class)
    ->ignoring('App\Services\Version\Adapters\Usfm');

arch('version import adapters are named as such')
    ->expect('App\Services\Version\Adapters')
    ->toHaveSuffix('Adapter')
    ->ignoring('App\Services\Version\Adapters\Usfm');

arch('domain exceptions render the shared JSON contract')
    ->expect('App\Exceptions')
    ->toExtend(CustomException::class)
    ->ignoring(CustomException::class);

arch('exceptions are named as such')
    ->expect('App\Exceptions')
    ->toHaveSuffix('Exception');

arch('form requests')
    ->expect('App\Http\Requests')
    ->toExtend(FormRequest::class)
    ->toHaveSuffix('Request');

arch('API resources')
    ->expect('App\Http\Resources')
    ->toExtend(JsonResource::class)
    ->toHaveSuffix('Resource');
