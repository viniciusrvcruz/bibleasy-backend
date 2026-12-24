<?php

declare(strict_types=1);

namespace App\Services\Version;

use App\Exceptions\Version\VersionImportException;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Reads the structure (books, chapters and verse numbers) of an Api.Bible version,
 * in the JSON format accepted by JsonYouVersionAdapter. Verse text is discarded.
 *
 * Api.Bible has no endpoint listing every verse, so the whole Bible is requested as one
 * passage. Each response is capped at 200 verses and tells where it stopped, which takes
 * about 160 requests per version instead of one per chapter (1189).
 */
class ApiBibleStructureService
{
    private const int TIMEOUT_SECONDS = 30;

    private const int MAX_ATTEMPTS = 3;

    private const int RETRY_DELAY_MS = 1000;

    /** Matches "GEN.1.5" and grouped verses such as "NUM.1.5-NUM.1.16". */
    private const string VERSE_ID_PATTERN = '/^(?<chapter>[A-Z0-9]{3}\.\d+)\.(?<first>\d+)[a-z]?(?:-(?<lastChapter>[A-Z0-9]{3}\.\d+)\.(?<last>\d+)[a-z]?)?$/';

    /**
     * @param  Closure(): void|null  $onPassageFetched  Called after each passage request
     * @return array{books: list<array{id: string, title: string, chapters: list<array{id: string, verses: list<array{id: string}>}>}>}
     *
     * @throws VersionImportException
     */
    public function fetch(string $externalVersionId, ?Closure $onPassageFetched = null): array
    {
        $books = $this->fetchBooks($externalVersionId);
        $chapterIds = collect($books)->flatMap(fn (array $book) => $book['chapterIds'])->all();
        $verses = $this->fetchVerseNumbers($externalVersionId, $chapterIds, $onPassageFetched);

        return [
            'books' => array_map(fn (array $book) => [
                'id' => $book['id'],
                'title' => $book['title'],
                'chapters' => array_map(
                    fn (string $chapterId) => $this->buildChapter($chapterId, $verses[$chapterId] ?? []),
                    $book['chapterIds']
                ),
            ], $books),
        ];
    }

    /**
     * @return non-empty-list<array{id: string, title: string, chapterIds: non-empty-list<string>}>
     */
    private function fetchBooks(string $externalVersionId): array
    {
        $data = $this->get("bibles/{$externalVersionId}/books", ['include-chapters' => 'true']);

        $books = [];

        foreach ($data as $book) {
            // Introductions come as a chapter numbered "intro" and are not part of the structure.
            $chapterIds = collect($book['chapters'] ?? [])
                ->filter(fn (array $chapter) => ctype_digit((string) ($chapter['number'] ?? '')))
                ->map(fn (array $chapter) => (string) $chapter['id'])
                ->values()
                ->all();

            if ($chapterIds === []) {
                throw new VersionImportException('missing_chapters', "Api.Bible returned no chapters for book '{$book['id']}'");
            }

            $books[] = ['id' => $book['id'], 'title' => $book['name'], 'chapterIds' => $chapterIds];
        }

        if ($books === []) {
            throw new VersionImportException('missing_books', "Api.Bible returned no books for version '{$externalVersionId}'");
        }

        return $books;
    }

    /**
     * @param  non-empty-list<string>  $chapterIds
     * @return array<string, array<int, true>> Verse numbers as keys, grouped by chapter ID
     */
    private function fetchVerseNumbers(string $externalVersionId, array $chapterIds, ?Closure $onPassageFetched): array
    {
        $verses = [];
        $start = $chapterIds[0];
        $end = $chapterIds[array_key_last($chapterIds)];

        while (true) {
            $passage = $this->get("bibles/{$externalVersionId}/passages/{$start}-{$end}", [
                'content-type' => 'json',
                'include-notes' => 'false',
                'include-titles' => 'false',
            ]);

            $this->collectVerses($passage['content'] ?? [], $verses);

            if ($onPassageFetched !== null) {
                $onPassageFetched();
            }

            // "GEN.49.1-EXO.6.18" stopped at "EXO.6.18". The next request starts at that same
            // verse because the ID of the following one is unknown (it may be in another chapter).
            $lastVerseId = last(explode('-', (string) ($passage['id'] ?? '')));

            // Asking again from the last verse and getting nothing new means there is nothing left.
            if ($lastVerseId === $start || $lastVerseId === '') {
                return $verses;
            }

            $start = $lastVerseId;
        }
    }

    /**
     * @param  array<int, mixed>  $items
     * @param  array<string, array<int, true>>  $verses
     */
    private function collectVerses(array $items, array &$verses): void
    {
        foreach ($items as $item) {
            $verseId = $item['attrs']['verseId'] ?? null;

            if (is_string($verseId)) {
                $this->addVerse($verseId, $verses);
            }

            $this->collectVerses($item['items'] ?? [], $verses);
        }
    }

    /**
     * Grouped verses are expanded so every number exists on its own.
     *
     * @param  array<string, array<int, true>>  $verses
     */
    private function addVerse(string $verseId, array &$verses): void
    {
        $matches = [];

        if (preg_match(self::VERSE_ID_PATTERN, $verseId, $matches) !== 1
            || ($matches['lastChapter'] ?? $matches['chapter']) !== $matches['chapter']) {
            throw new VersionImportException('invalid_verse_id', "Unsupported Api.Bible verse ID '{$verseId}'");
        }

        foreach (range((int) $matches['first'], (int) ($matches['last'] ?? $matches['first'])) as $number) {
            $verses[$matches['chapter']][$number] = true;
        }
    }

    /**
     * @param  array<int, true>  $verses
     * @return array{id: string, verses: list<array{id: string}>}
     */
    private function buildChapter(string $chapterId, array $verses): array
    {
        if ($verses === []) {
            throw new VersionImportException('missing_verses', "Api.Bible returned no verses for chapter '{$chapterId}'");
        }

        ksort($verses);

        return [
            'id' => last(explode('.', $chapterId)),
            'verses' => array_map(fn (int $number) => ['id' => (string) $number], array_keys($verses)),
        ];
    }

    /**
     * @param  array<string, string>  $query
     * @return array<array-key, mixed>
     */
    private function get(string $path, array $query): array
    {
        $baseUrl = rtrim((string) config('services.api_bible.base_url'), '/');
        $key = config('services.api_bible.key');

        if ($baseUrl === '' || empty($key)) {
            throw new VersionImportException('external_api_error', 'API Bible is not configured.');
        }

        try {
            $response = Http::withHeaders(['api-key' => $key])
                ->timeout(self::TIMEOUT_SECONDS)
                ->retry(self::MAX_ATTEMPTS, self::RETRY_DELAY_MS, $this->isTemporaryFailure(...), throw: false)
                ->get("{$baseUrl}/{$path}", $query);
        } catch (ConnectionException $e) {
            throw new VersionImportException('external_api_error', "Could not connect to Api.Bible: {$e->getMessage()}");
        }

        if (! $response->successful()) {
            throw new VersionImportException('external_api_error', "Api.Bible request failed (HTTP {$response->status()}) for '{$path}'");
        }

        $data = $response->json('data');

        if (! is_array($data)) {
            throw new VersionImportException('external_api_error', "Invalid Api.Bible response for '{$path}'");
        }

        return $data;
    }

    private function isTemporaryFailure(Throwable $e): bool
    {
        return $e instanceof ConnectionException
            || ($e instanceof RequestException && ($e->response->serverError() || $e->response->tooManyRequests()));
    }
}
