<?php

declare(strict_types=1);

namespace App\Services\Chapter\Adapters;

use App\Enums\BookAbbreviationEnum;
use App\Enums\ChapterTrackingProviderEnum;
use App\Exceptions\Chapter\ChapterSourceException;
use App\Models\Chapter;
use App\Models\Version;
use App\Services\Chapter\DTOs\ChapterResponseDTO;
use App\Services\Chapter\DTOs\ChapterTrackingDTO;
use App\Services\Chapter\Parsers\ApiBibleContentParser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Fetches chapter content from api.bible and maps to ChapterResponseDTO.
 * Raw API response is cached; parsing and DTO building run on every request.
 * Validates chapter exists in DB before making external requests.
 *
 * @extends AbstractCachedChapterAdapter<array<array-key, mixed>>
 */
class ApiBibleChapterAdapter extends AbstractCachedChapterAdapter
{
    public function __construct(
        private readonly ApiBibleContentParser $parser
    ) {}

    protected function fetchRawChapter(
        Version $version,
        BookAbbreviationEnum $abbreviation,
        int $number
    ): array {
        $this->validateChapterExists($version, $abbreviation, $number);

        $externalId = $version->external_version_id;

        if ($externalId === null) {
            throw ChapterSourceException::externalApiError("Version {$version->id} has no Api.Bible ID.");
        }

        $baseUrl = rtrim((string) config('services.api_bible.base_url'), '/');
        $key = config('services.api_bible.key');

        if (empty($baseUrl) || empty($key)) {
            throw ChapterSourceException::externalApiError('API Bible is not configured.');
        }

        $bookId = strtoupper($abbreviation->value);
        $url = "{$baseUrl}/bibles/{$externalId}/chapters/{$bookId}.{$number}";

        $response = Http::withHeaders(['api-key' => $key])
            ->timeout(5)
            ->get($url, [
                'content-type' => 'json',
                'include-notes' => 'true',
                'include-titles' => 'true',
            ]);

        if (! $response->successful()) {
            $this->throwExternalApiErrorForFailedResponse($response, $externalId, $bookId, $number);
        }

        $data = $response->json();
        if (! is_array($data) || ! isset($data['data']['content']) || ! is_array($data['data']['content'])) {
            throw ChapterSourceException::invalidResponse('Invalid API Bible response structure.');
        }

        return $data;
    }

    protected function processRawToDto(
        array $raw,
        Version $version,
        BookAbbreviationEnum $abbreviation,
        int $number
    ): ChapterResponseDTO {
        $content = $raw['data']['content'];
        $bookId = $raw['data']['bookId'] ?? strtoupper($abbreviation->value);
        $chapterNumber = (string) ($raw['data']['number'] ?? $number);

        $verses = $this->parser->parse(
            content: $content,
            bookId: $bookId,
            chapterNumber: $chapterNumber,
            versionAbbreviation: $version->abbreviation
        );

        $book = $version->books()->where('abbreviation', $abbreviation)->first();
        $bookName = $book->name ?? $abbreviation->value;

        return new ChapterResponseDTO(
            number: $number,
            bookName: $bookName,
            bookAbbreviation: $abbreviation,
            verses: $verses,
            tracking: $this->extractTracking($raw)
        );
    }

    /**
     * Api.Bible requires every display of its content to be reported to FUMS with the
     * token of the request that served it. The token lives in the cached raw response,
     * so cached chapters keep reporting it.
     *
     * @param  array<array-key, mixed>  $raw
     */
    private function extractTracking(array $raw): ?ChapterTrackingDTO
    {
        $token = $raw['meta']['fumsToken'] ?? null;

        if (! is_string($token) || $token === '') {
            return null;
        }

        return new ChapterTrackingDTO(
            provider: ChapterTrackingProviderEnum::FUMS,
            token: $token
        );
    }

    /**
     * @throws ChapterSourceException
     */
    private function throwExternalApiErrorForFailedResponse(
        Response $response,
        string $externalVersionId,
        string $bookId,
        int $chapterNumber
    ): never {
        $decoded = $response->json();
        $payloadStr = is_array($decoded)
            ? json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : $response->body();

        throw ChapterSourceException::externalApiError(
            sprintf(
                'API Bible request failed (HTTP %d %s) for bible %s, chapter %s.%d. Response: %s',
                $response->status(),
                $response->reason(),
                $externalVersionId,
                $bookId,
                $chapterNumber,
                Str::limit((string) $payloadStr, 500)
            )
        );
    }

    /**
     * Ensure chapter exists in DB before calling external API (rate limit protection).
     *
     * @throws ChapterSourceException
     */
    private function validateChapterExists(Version $version, BookAbbreviationEnum $abbreviation, int $number): void
    {
        $exists = Chapter::where('number', $number)
            ->whereHas('book', fn (Builder $query) => $query
                ->where('abbreviation', $abbreviation)
                ->where('version_id', $version->id))
            ->exists();

        if (! $exists) {
            throw ChapterSourceException::chapterNotFound(
                "Chapter {$number} not found for the given book and version."
            );
        }
    }
}
