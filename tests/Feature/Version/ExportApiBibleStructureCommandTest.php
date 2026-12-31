<?php

declare(strict_types=1);

use App\Services\Version\Adapters\JsonYouVersionAdapter;
use App\Services\Version\DTOs\FileDTO;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Illuminate\Testing\PendingCommand;

use function Pest\Laravel\artisan;

/**
 * @param  array<int, string>  $chapterNumbers
 * @return array<string, mixed>
 */
function apiBibleBook(string $id, string $name, array $chapterNumbers): array
{
    return [
        'id' => $id,
        'name' => $name,
        'chapters' => array_map(fn (string $number) => ['id' => "{$id}.{$number}", 'number' => $number], $chapterNumbers),
    ];
}

/**
 * @param  array<int, string>  $verseIds
 * @return array<string, mixed>
 */
function apiBiblePassage(string $id, array $verseIds): array
{
    return ['data' => [
        'id' => $id,
        'content' => [[
            'name' => 'para',
            'type' => 'tag',
            'items' => array_map(fn (string $verseId) => [
                'type' => 'text',
                'text' => 'Licensed text',
                'attrs' => ['verseId' => $verseId],
            ], $verseIds),
        ]],
    ]];
}

function exportApiBibleStructure(string $externalVersionId = 'bible-01'): PendingCommand
{
    $command = artisan('api-bible:export-structure', ['external_version_id' => $externalVersionId]);
    assert($command instanceof PendingCommand);

    return $command;
}

describe('api-bible:export-structure', function () {
    beforeEach(function () {
        config([
            'services.api_bible.key' => 'test-key',
            'services.api_bible.base_url' => 'https://api.test/v1',
        ]);
        Storage::fake('local');
        Http::preventStrayRequests();
        Sleep::fake();
    });

    it('follows truncated passages across books and exports a file the import adapter accepts', function () {
        Http::fake([
            'api.test/v1/bibles/bible-01/books*' => Http::response(['data' => [
                apiBibleBook('JON', 'Jonas', ['intro', '1', '2']),
                apiBibleBook('MIC', 'Miqueias', ['1']),
            ]]),
            'api.test/v1/bibles/bible-01/passages/JON.1-MIC.1*' => Http::response(
                apiBiblePassage('JON.1.1-JON.2.1', ['JON.1.1', 'JON.1.2', 'JON.2.1'])
            ),
            'api.test/v1/bibles/bible-01/passages/JON.2.1-MIC.1*' => Http::response(
                apiBiblePassage('JON.2.1-MIC.1.2', ['JON.2.1', 'JON.2.2', 'MIC.1.1', 'MIC.1.2'])
            ),
            'api.test/v1/bibles/bible-01/passages/MIC.1.2-MIC.1*' => Http::response(
                apiBiblePassage('MIC.1.2', ['MIC.1.2'])
            ),
        ]);

        exportApiBibleStructure()
            ->expectsOutputToContain('Exported 2 books, 3 chapters and 6 verses.')
            ->assertSuccessful();

        $json = File::get(Storage::disk('local')->path('version-structures/bible-01.json'));
        $version = app(JsonYouVersionAdapter::class)->adapt([new FileDTO($json, 'bible-01.json', 'json')]);

        $structure = $version->books->mapWithKeys(fn ($book) => [
            $book->name => $book->chapters->mapWithKeys(
                fn ($chapter) => [$chapter->number => $chapter->verses->pluck('number')->all()]
            )->all(),
        ])->all();

        expect($structure)->toBe([
            'Jonas' => [1 => [1, 2], 2 => [1, 2]],
            'Miqueias' => [1 => [1, 2]],
        ])->and($json)->not->toContain('Licensed text');

        Http::assertSentCount(4);
        Http::assertSent(fn (Request $request) => $request->hasHeader('api-key', 'test-key'));
    });

    it('expands grouped verses, including when the passage stops inside one', function () {
        Http::fake([
            'api.test/v1/bibles/bible-01/books*' => Http::response(['data' => [apiBibleBook('JOS', 'Josué', ['12'])]]),
            'api.test/v1/bibles/bible-01/passages/JOS.12-JOS.12*' => Http::response(
                apiBiblePassage('JOS.12.1-JOS.12.5', ['JOS.12.1', 'JOS.12.2-JOS.12.5'])
            ),
            'api.test/v1/bibles/bible-01/passages/JOS.12.5-JOS.12*' => Http::response(
                apiBiblePassage('JOS.12.2-JOS.12.5', ['JOS.12.2-JOS.12.5'])
            ),
        ]);

        exportApiBibleStructure()->assertSuccessful();

        $structure = File::json(Storage::disk('local')->path('version-structures/bible-01.json'));

        expect(array_column($structure['books'][0]['chapters'][0]['verses'], 'id'))->toBe(['1', '2', '3', '4', '5']);
    });

    it('fails without writing a file when a chapter comes without verses', function () {
        Http::fake([
            'api.test/v1/bibles/bible-01/books*' => Http::response(['data' => [apiBibleBook('JON', 'Jonas', ['1', '2'])]]),
            'api.test/v1/bibles/bible-01/passages/*' => Http::response(apiBiblePassage('JON.1.1', ['JON.1.1'])),
        ]);

        exportApiBibleStructure()
            ->expectsOutputToContain("Api.Bible returned no verses for chapter 'JON.2'")
            ->assertFailed();

        expect(Storage::disk('local')->allFiles())->toBe([]);
    });

    it('retries temporary failures', function () {
        Http::fake([
            'api.test/v1/bibles/bible-01/books*' => Http::sequence()
                ->push(status: 503)
                ->push(['data' => [apiBibleBook('JON', 'Jonas', ['1'])]]),
            'api.test/v1/bibles/bible-01/passages/*' => Http::response(apiBiblePassage('JON.1.1', ['JON.1.1'])),
        ]);

        exportApiBibleStructure()->assertSuccessful();
    });

    it('does not retry when Api.Bible rejects the request', function () {
        Http::fake(['api.test/*' => Http::response(['message' => 'Forbidden'], 403)]);

        exportApiBibleStructure()
            ->expectsOutputToContain('HTTP 403')
            ->assertFailed();

        Http::assertSentCount(1);
    });

    it('does not call Api.Bible when it is not configured or the ID is invalid', function (?string $key, string $id, string $message) {
        config(['services.api_bible.key' => $key]);
        Http::fake();

        exportApiBibleStructure($id)
            ->expectsOutputToContain($message)
            ->assertFailed();

        Http::assertNothingSent();
    })->with([
        'missing key' => [null, 'bible-01', 'API Bible is not configured.'],
        'invalid ID' => ['test-key', '../bible', 'Invalid Api.Bible version ID'],
    ]);
});
