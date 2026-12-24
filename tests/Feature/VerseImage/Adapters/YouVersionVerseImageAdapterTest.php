<?php

declare(strict_types=1);

use App\Enums\VersionLanguageEnum;
use App\Services\VerseImage\Adapters\YouVersionVerseImageAdapter;
use GuzzleHttp\Exception\ResponseTransferException;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    config([
        'services.youversion.base_url' => 'https://api.youversion.test/v1',
        'services.youversion.app_key' => 'test-app-key',
    ]);

    $this->image = fn (array $overrides = []): array => [
        'id' => 'image-1',
        'image_url' => 'https://cdn.youversion.com/images/base/image-1/1280x2276.jpg',
        'passage_id' => 'JHN.3.16',
        'attribution' => '© YouVersion',
        'language_tag' => 'pt',
        'width' => 1280,
        'height' => 2276,
        'aspect_ratio' => 0.562,
        ...$overrides,
    ];

    $this->fakeImages = function (array $images, array $headers = ['Cache-Control' => 'private, max-age=3600']): void {
        Http::fake(['*' => Http::response([
            'data' => $images,
            'total_size' => count($images),
            'next_page_token' => null,
        ], 200, $headers)]);
    };

    $this->adapter = fn (): YouVersionVerseImageAdapter => app(YouVersionVerseImageAdapter::class);
});

describe('YouVersionVerseImageAdapter', function () {
    describe('request', function () {
        it('sends the App Key, passage, language range and page size to the images endpoint', function () {
            ($this->fakeImages)([($this->image)()]);

            ($this->adapter)()->getImages('1CO.13.4-7', VersionLanguageEnum::PORTUGUESE_BR);

            Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
                && str_starts_with($request->url(), 'https://api.youversion.test/v1/images?')
                && $request->hasHeader(YouVersionVerseImageAdapter::APP_KEY_HEADER, 'test-app-key')
                && str_contains($request->url(), 'passage_id=1CO.13.4-7')
                && str_contains($request->url(), 'language_ranges%5B%5D=pt&')
                && str_contains($request->url(), 'page_size='.YouVersionVerseImageAdapter::PAGE_SIZE));
        });

        it('maps the version language to the language range the images endpoint recognizes', function (VersionLanguageEnum $language, string $range) {
            ($this->fakeImages)([]);

            ($this->adapter)()->getImages('JHN.3.16', $language);

            Http::assertSent(fn (Request $request): bool => str_contains($request->url(), "language_ranges%5B%5D={$range}&"));
        })->with([
            'portuguese' => [VersionLanguageEnum::PORTUGUESE_BR, 'pt'],
            'english' => [VersionLanguageEnum::ENGLISH, 'en'],
        ]);

        it('has a language range for every version language', function (VersionLanguageEnum $language) {
            ($this->fakeImages)([]);

            ($this->adapter)()->getImages('JHN.3.16', $language);

            Http::assertSent(fn (Request $request): bool => preg_match('/language_ranges%5B%5D=[a-z]{2}(?:-[A-Z]{2})?&/', $request->url()) === 1);
        })->with(VersionLanguageEnum::cases());

        it('returns an uncacheable empty list without calling the API when it is not configured', function (array $config) {
            config($config);
            $log = Log::spy();
            Http::fake();

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toBeEmpty()
                ->and($result->maxAge)->toBeNull();
            Http::assertNothingSent();
            $log->shouldHaveReceived('warning')->once();
        })->with([
            'no app key' => [['services.youversion.app_key' => null]],
            'empty app key' => [['services.youversion.app_key' => '']],
            'no base url' => [['services.youversion.base_url' => null]],
        ]);
    });

    describe('success', function () {
        it('maps each image record to a DTO with one URL per size', function () {
            ($this->fakeImages)([($this->image)()]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);
            $image = $result->images->sole();

            expect($image->id)->toBe('image-1')
                ->and($image->passageId)->toBe('JHN.3.16')
                ->and($image->thumbUrl)->toBe('https://cdn.youversion.com/images/base/image-1/1280x2276.jpg?size=thumb')
                ->and($image->cardUrl)->toBe('https://cdn.youversion.com/images/base/image-1/1280x2276.jpg?size=card')
                ->and($image->fullUrl)->toBe('https://cdn.youversion.com/images/base/image-1/1280x2276.jpg?size=full')
                ->and($image->width)->toBe(1280)
                ->and($image->height)->toBe(2276)
                ->and($image->aspectRatio)->toBe(0.562)
                ->and($image->attribution)->toBe('© YouVersion');
        });

        it('keeps the query parameters already on the image URL when adding the size', function (string $imageUrl, string $expectedThumbUrl) {
            ($this->fakeImages)([($this->image)(['image_url' => $imageUrl])]);

            $image = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH)->images->sole();

            expect($image->thumbUrl)->toBe($expectedThumbUrl);
        })->with([
            'existing parameter' => [
                'https://cdn.youversion.com/images/base/image-1/1280x1280.jpg?v=2',
                'https://cdn.youversion.com/images/base/image-1/1280x1280.jpg?v=2&size=thumb',
            ],
            'existing size is replaced' => [
                'https://cdn.youversion.com/images/base/image-1/1280x1280.jpg?size=full',
                'https://cdn.youversion.com/images/base/image-1/1280x1280.jpg?size=thumb',
            ],
        ]);

        it('keeps the order of the provider', function () {
            ($this->fakeImages)([
                ($this->image)(['id' => 'first']),
                ($this->image)(['id' => 'second']),
                ($this->image)(['id' => 'third']),
            ]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images->pluck('id')->all())->toBe(['first', 'second', 'third']);
        });

        it('returns at most one page of images', function () {
            $images = array_map(
                fn (int $index): array => ($this->image)(['id' => "image-{$index}"]),
                range(1, YouVersionVerseImageAdapter::PAGE_SIZE + 2),
            );
            ($this->fakeImages)($images);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toHaveCount(YouVersionVerseImageAdapter::PAGE_SIZE);
        });

        it('treats a missing or blank attribution as absent', function (array $overrides) {
            ($this->fakeImages)([($this->image)($overrides)]);

            $image = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH)->images->sole();

            expect($image->attribution)->toBeNull();
        })->with([
            'null' => [['attribution' => null]],
            'empty' => [['attribution' => '']],
            'blank' => [['attribution' => '  ']],
        ]);

        it('derives the aspect ratio from the dimensions when the provider omits it', function () {
            ($this->fakeImages)([($this->image)(['aspect_ratio' => null, 'width' => 1280, 'height' => 1280])]);

            $image = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH)->images->sole();

            expect($image->aspectRatio)->toBe(1.0);
        });

        it('accepts a whole-number aspect ratio', function () {
            ($this->fakeImages)([($this->image)(['aspect_ratio' => 1, 'width' => 1280, 'height' => 1280])]);

            $image = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH)->images->sole();

            expect($image->aspectRatio)->toBe(1.0);
        });

        it('skips malformed image records and logs them', function (array $overrides) {
            $log = Log::spy();
            ($this->fakeImages)([($this->image)(['id' => 'valid']), ($this->image)($overrides)]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images->pluck('id')->all())->toBe(['valid']);
            $log->shouldHaveReceived('warning')->once();
        })->with([
            'missing id' => [['id' => null]],
            'empty passage' => [['passage_id' => '']],
            'missing image url' => [['image_url' => null]],
            'image url not https' => [['image_url' => 'http://cdn.youversion.com/images/base/x/1.jpg']],
            'image url not a url' => [['image_url' => 'javascript:alert(1)']],
            'zero width' => [['width' => 0]],
            'string height' => [['height' => '2276']],
        ]);

        it('skips records that are not objects', function () {
            ($this->fakeImages)([($this->image)(), 'not-an-image', null]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toHaveCount(1);
        });

        it('returns an uncacheable empty list when every image record is malformed', function () {
            $log = Log::spy();
            ($this->fakeImages)([($this->image)(['width' => '1280']), ($this->image)(['id' => 1])]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toBeEmpty()
                ->and($result->maxAge)->toBeNull();
            $log->shouldHaveReceived('warning')->once();
        });

        it('keeps the provider max-age when only some image records are malformed', function () {
            ($this->fakeImages)([($this->image)(), ($this->image)(['width' => '1280'])]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toHaveCount(1)
                ->and($result->maxAge)->toBe(3600);
        });

        it('keeps the provider max-age when the list of images is empty', function () {
            ($this->fakeImages)([]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toBeEmpty()
                ->and($result->maxAge)->toBe(3600);
        });

        it('does not keep responses: every call reaches the provider', function () {
            ($this->fakeImages)([($this->image)()]);

            ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);
            ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            Http::assertSentCount(2);
        });

        it('returns an uncacheable empty list when the body has no data array', function (mixed $body) {
            $log = Log::spy();
            Http::fake(['*' => Http::response($body, 200, ['Cache-Control' => 'private, max-age=3600'])]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toBeEmpty()
                ->and($result->maxAge)->toBeNull();
            $log->shouldHaveReceived('warning')->once();
        })->with([
            'no data key' => [['images' => []]],
            'data not a list' => [['data' => 'oops']],
            'not json' => ['<html>oops</html>'],
        ]);
    });

    describe('max-age', function () {
        it('hands back the max-age of the provider response', function (array $headers, ?int $expected) {
            ($this->fakeImages)([($this->image)()], $headers);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->maxAge)->toBe($expected);
        })->with([
            'private max-age' => [['Cache-Control' => 'private, max-age=3600'], 3600],
            'max-age first' => [['Cache-Control' => 'max-age=600, private'], 600],
            'minus the Age header' => [['Cache-Control' => 'private, max-age=3600', 'Age' => '600'], 3000],
            'already expired' => [['Cache-Control' => 'private, max-age=3600', 'Age' => '3600'], null],
            'zero max-age' => [['Cache-Control' => 'private, max-age=0'], null],
            'no Cache-Control' => [[], null],
            'no max-age' => [['Cache-Control' => 'private'], null],
            'only s-maxage' => [['Cache-Control' => 's-maxage=600'], null],
            'no-store' => [['Cache-Control' => 'no-store, max-age=600'], null],
            'no-cache' => [['Cache-Control' => 'private, no-cache, max-age=600'], null],
        ]);
    });

    describe('failures', function () {
        it('returns an empty list with the provider max-age when there is no art (204)', function () {
            $log = Log::spy();
            Http::fake(['*' => Http::response(null, 204, ['Cache-Control' => 'private, max-age=3600'])]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::PORTUGUESE_BR);

            expect($result->images)->toBeEmpty()
                ->and($result->maxAge)->toBe(3600);
            $log->shouldHaveReceived('info')->once();
        });

        it('returns an uncacheable empty list when there is no art and no max-age (204)', function () {
            Http::fake(['*' => Http::response(null, 204)]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::PORTUGUESE_BR);

            expect($result->images)->toBeEmpty()
                ->and($result->maxAge)->toBeNull();
        });

        it('returns an uncacheable empty list and logs a warning when rate limited (429)', function () {
            $log = Log::spy();
            Http::fake(['*' => Http::response('Rate limit exceeded.', 429, [
                'Content-Type' => 'text/plain',
                'Retry-After' => '30',
                'Cache-Control' => 'private, max-age=3600',
            ])]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toBeEmpty()
                ->and($result->maxAge)->toBeNull();
            $log->shouldHaveReceived('warning')
                ->withArgs(fn (string $message, array $context): bool => $context['status'] === 429 && $context['retry_after'] === '30')
                ->once();
        });

        it('returns an uncacheable empty list and logs a warning when the provider is down (5xx)', function (int $status) {
            $log = Log::spy();
            Http::fake(['*' => Http::response(['message' => 'Unavailable'], $status, ['Cache-Control' => 'private, max-age=3600'])]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toBeEmpty()
                ->and($result->maxAge)->toBeNull();
            $log->shouldHaveReceived('warning')
                ->withArgs(fn (string $message, array $context): bool => $context['status'] === $status)
                ->once();
        })->with([500, 502, 503, 504]);

        it('returns an uncacheable empty list and logs an error when the provider rejects the request', function (int $status) {
            $log = Log::spy();
            Http::fake(['*' => Http::response(['message' => 'Rejected'], $status)]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toBeEmpty()
                ->and($result->maxAge)->toBeNull();
            $log->shouldHaveReceived('error')
                ->withArgs(fn (string $message, array $context): bool => $context['status'] === $status)
                ->once();
        })->with([400, 401, 403, 404, 422]);

        it('returns an uncacheable empty list and logs a warning when the connection fails', function () {
            $log = Log::spy();
            Http::fake(['*' => Http::failedConnection()]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toBeEmpty()
                ->and($result->maxAge)->toBeNull();
            $log->shouldHaveReceived('warning')->once();
        });

        it('returns an uncacheable empty list when the transfer of the response breaks midway', function (int $status, string $level) {
            $log = Log::spy();
            Http::fake(['*' => fn (Request $request): PromiseInterface => Create::rejectionFor(new ResponseTransferException(
                'cURL error 18: transfer closed with outstanding read data remaining',
                $request->toPsrRequest(),
                new PsrResponse($status, ['Cache-Control' => 'private, max-age=3600'], 'par'),
            ))]);

            $result = ($this->adapter)()->getImages('JHN.3.16', VersionLanguageEnum::ENGLISH);

            expect($result->images)->toBeEmpty()
                ->and($result->maxAge)->toBeNull();
            $log->shouldHaveReceived($level)->once();
        })->with([
            'success' => [200, 'warning'],
            'rejected' => [403, 'error'],
            'rate limited' => [429, 'warning'],
            'unavailable' => [503, 'warning'],
        ]);
    });
});
