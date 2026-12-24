<?php

declare(strict_types=1);

namespace App\Services\VerseImage\Adapters;

use App\Enums\VersionLanguageEnum;
use App\Services\VerseImage\DTOs\VerseImageDTO;
use App\Services\VerseImage\DTOs\VerseImagesResponseDTO;
use App\Services\VerseImage\Interfaces\VerseImageProviderInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\Uri;
use Symfony\Component\HttpFoundation\Response as HttpStatus;

/**
 * Images API responses are private: they must never be cached server-side.
 */
class YouVersionVerseImageAdapter implements VerseImageProviderInterface
{
    public const int PAGE_SIZE = 20;

    public const string APP_KEY_HEADER = 'X-YVP-App-Key';

    private const int TIMEOUT_SECONDS = 5;

    private const int LOG_BODY_LIMIT = 500;

    public function getImages(string $passage, VersionLanguageEnum $language): VerseImagesResponseDTO
    {
        $baseUrl = rtrim((string) config('services.youversion.base_url'), '/');
        $appKey = config('services.youversion.app_key');

        $context = ['passage' => $passage, 'language' => $language->value];

        if ($baseUrl === '' || ! is_string($appKey) || $appKey === '') {
            Log::warning('Verse images: YouVersion is not configured.', $context);

            return VerseImagesResponseDTO::uncacheableEmpty();
        }

        $query = $this->buildQuery($passage, $language);

        try {
            $response = Http::withHeaders([self::APP_KEY_HEADER => $appKey])
                ->acceptJson()
                ->timeout(self::TIMEOUT_SECONDS)
                ->get("{$baseUrl}/images", $query);
        } catch (ConnectionException $exception) {
            Log::warning('Verse images: YouVersion request failed.', [...$context, 'error' => $exception->getMessage()]);

            return VerseImagesResponseDTO::uncacheableEmpty();
        } catch (RequestException $exception) {
            // Thrown even without throw(), when the transfer of a 4xx/5xx breaks midway.
            $this->logFailedResponse($exception->response, $context);

            return VerseImagesResponseDTO::uncacheableEmpty();
        }

        if ($response->status() === HttpStatus::HTTP_NO_CONTENT) {
            Log::info('Verse images: no art for passage.', $context);

            return new VerseImagesResponseDTO(images: collect(), maxAge: $this->maxAge($response));
        }

        if (! $response->successful()) {
            $this->logFailedResponse($response, $context);

            return VerseImagesResponseDTO::uncacheableEmpty();
        }

        $items = $response->json('data');

        if (! is_array($items)) {
            Log::warning('Verse images: unexpected YouVersion response structure.', [
                ...$context,
                'body' => Str::limit($response->body(), self::LOG_BODY_LIMIT),
            ]);

            return VerseImagesResponseDTO::uncacheableEmpty();
        }

        $images = collect($items)
            ->map(fn (mixed $item): ?VerseImageDTO => $this->toDto($item))
            ->filter()
            ->values()
            ->take(self::PAGE_SIZE);

        if ($images->count() < min(count($items), self::PAGE_SIZE)) {
            Log::warning('Verse images: skipped malformed image records.', [
                ...$context,
                'received' => count($items),
                'kept' => $images->count(),
            ]);
        }

        // Every record was malformed: not the same as having no art, so it must not be stored.
        if ($items !== [] && $images->isEmpty()) {
            return VerseImagesResponseDTO::uncacheableEmpty();
        }

        return new VerseImagesResponseDTO(images: $images, maxAge: $this->maxAge($response));
    }

    private function imagesLanguageRange(VersionLanguageEnum $language): string
    {
        // /images doesn't fall back from a regional tag, so pt-BR would miss art tagged pt.
        return match ($language) {
            VersionLanguageEnum::PORTUGUESE_BR => 'pt',
            VersionLanguageEnum::ENGLISH => 'en',
        };
    }

    private function buildQuery(string $passage, VersionLanguageEnum $language): string
    {
        $query = http_build_query([
            'passage_id' => $passage,
            'language_ranges' => [$this->imagesLanguageRange($language)],
            'page_size' => self::PAGE_SIZE,
        ], '', '&', PHP_QUERY_RFC3986);

        // The API expects `language_ranges[]`, but http_build_query emits `language_ranges[0]`.
        return (string) preg_replace('/%5B\d+%5D=/', '%5B%5D=', $query);
    }

    private function toDto(mixed $item): ?VerseImageDTO
    {
        if (! is_array($item)) {
            return null;
        }

        $id = $item['id'] ?? null;
        $imageUrl = $item['image_url'] ?? null;
        $passageId = $item['passage_id'] ?? null;
        $width = $item['width'] ?? null;
        $height = $item['height'] ?? null;
        $aspectRatio = $item['aspect_ratio'] ?? null;
        $attribution = $item['attribution'] ?? null;

        if (
            ! is_string($id) || $id === ''
            || ! is_string($passageId) || $passageId === ''
            || ! is_string($imageUrl) || ! $this->isHttpsUrl($imageUrl)
            || ! is_int($width) || $width <= 0
            || ! is_int($height) || $height <= 0
        ) {
            return null;
        }

        $hasAspectRatio = (is_int($aspectRatio) || is_float($aspectRatio)) && $aspectRatio > 0;

        return new VerseImageDTO(
            id: $id,
            passageId: $passageId,
            thumbUrl: $this->sizedUrl($imageUrl, 'thumb'),
            cardUrl: $this->sizedUrl($imageUrl, 'card'),
            fullUrl: $this->sizedUrl($imageUrl, 'full'),
            width: $width,
            height: $height,
            aspectRatio: $hasAspectRatio ? (float) $aspectRatio : round($width / $height, 3),
            attribution: is_string($attribution) && trim($attribution) !== '' ? $attribution : null,
        );
    }

    private function isHttpsUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && str_starts_with($url, 'https://');
    }

    private function sizedUrl(string $imageUrl, string $size): string
    {
        return Uri::of($imageUrl)->withQuery(['size' => $size])->value();
    }

    private function maxAge(Response $response): ?int
    {
        $cacheControl = strtolower($response->header('Cache-Control'));

        if (str_contains($cacheControl, 'no-store') || str_contains($cacheControl, 'no-cache')) {
            return null;
        }

        // The leading boundary keeps s-maxage from matching.
        if (preg_match('/(?:^|,)\s*max-age\s*=\s*"?(\d+)"?/', $cacheControl, $matches) !== 1) {
            return null;
        }

        $maxAge = (int) $matches[1] - max(0, (int) $response->header('Age'));

        return $maxAge > 0 ? $maxAge : null;
    }

    /**
     * @param  array<string, string>  $context
     */
    private function logFailedResponse(Response $response, array $context): void
    {
        $context = [
            ...$context,
            'status' => $response->status(),
            'body' => Str::limit($response->body(), self::LOG_BODY_LIMIT),
        ];

        if ($response->status() === HttpStatus::HTTP_TOO_MANY_REQUESTS) {
            Log::warning('Verse images: YouVersion rate limit reached.', [
                ...$context,
                'retry_after' => $response->header('Retry-After'),
            ]);

            return;
        }

        if ($response->serverError()) {
            Log::warning('Verse images: YouVersion is unavailable.', $context);

            return;
        }

        Log::error('Verse images: YouVersion rejected the request.', $context);
    }
}
