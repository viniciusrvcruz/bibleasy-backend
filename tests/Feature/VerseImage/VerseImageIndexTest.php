<?php

declare(strict_types=1);

use App\Enums\VersionLanguageEnum;
use App\Support\VerseImageRateLimit;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.youversion.base_url' => 'https://api.youversion.test/v1',
        'services.youversion.app_key' => 'test-app-key',
    ]);

    $this->url = fn (string $passage = 'PSA.23.1-3', string $language = 'pt_br'): string => '/api/verse-images?'.http_build_query([
        'passage' => $passage,
        'language' => $language,
    ]);

    $this->fakeImages = function (array $headers = ['Cache-Control' => 'private, max-age=3600']): void {
        Http::fake(['*' => Http::response([
            'data' => [[
                'id' => 'image-1',
                'image_url' => 'https://cdn.youversion.com/images/base/image-1/1280x1280.jpg',
                'passage_id' => 'PSA.23.1-3',
                'attribution' => '© YouVersion',
                'language_tag' => 'pt',
                'width' => 1280,
                'height' => 1280,
                'aspect_ratio' => 1.0,
            ]],
            'total_size' => 1,
            'next_page_token' => null,
        ], 200, $headers)]);
    };
});

describe('GET /api/verse-images', function () {
    it('returns the images of the passage as a list', function () {
        ($this->fakeImages)();

        $response = $this->getJson(($this->url)());

        $response->assertOk()
            ->assertExactJson([[
                'id' => 'image-1',
                'passage_id' => 'PSA.23.1-3',
                'urls' => [
                    'thumb' => 'https://cdn.youversion.com/images/base/image-1/1280x1280.jpg?size=thumb',
                    'card' => 'https://cdn.youversion.com/images/base/image-1/1280x1280.jpg?size=card',
                    'full' => 'https://cdn.youversion.com/images/base/image-1/1280x1280.jpg?size=full',
                ],
                'width' => 1280,
                'height' => 1280,
                'aspect_ratio' => 1.0,
                'attribution' => '© YouVersion',
            ]]);
    });

    it('lets only the browser keep the response, for as long as the provider allows', function () {
        ($this->fakeImages)();

        $response = $this->getJson(($this->url)());

        expect($response->headers->get('Cache-Control'))->toBe('max-age=3600, private');
    });

    it('forbids storing the response when the provider sends no max-age', function () {
        ($this->fakeImages)([]);

        $response = $this->getJson(($this->url)());

        $response->assertOk();
        expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue()
            ->and($response->headers->hasCacheControlDirective('public'))->toBeFalse()
            ->and($response->headers->hasCacheControlDirective('max-age'))->toBeFalse();
    });

    it('returns an uncacheable empty list when the provider fails', function (int $status) {
        Http::fake(['*' => Http::response('Failure', $status, ['Cache-Control' => 'private, max-age=3600'])]);

        $response = $this->getJson(($this->url)());

        $response->assertOk()->assertExactJson([]);
        expect($response->headers->getCacheControlDirective('no-store'))->toBeTrue()
            ->and($response->headers->hasCacheControlDirective('max-age'))->toBeFalse();
    })->with([
        'rate limited' => [429],
        'server error' => [500],
        'bad gateway' => [502],
        'unavailable' => [503],
    ]);

    it('returns an empty list when there is no art for the passage (204)', function () {
        Http::fake(['*' => Http::response(null, 204, ['Cache-Control' => 'private, max-age=600'])]);

        $response = $this->getJson(($this->url)());

        $response->assertOk()->assertExactJson([]);
        expect($response->headers->get('Cache-Control'))->toBe('max-age=600, private');
    });

    it('asks the provider in the language of the version', function (VersionLanguageEnum $language) {
        ($this->fakeImages)();

        $this->getJson(($this->url)(language: $language->value))->assertOk();

        Http::assertSentCount(1);
    })->with(VersionLanguageEnum::cases());

    describe('validation', function () {
        it('accepts a single verse or a range within one chapter', function (string $passage) {
            ($this->fakeImages)();

            $this->getJson(($this->url)(passage: $passage))->assertOk();
        })->with([
            'single verse' => ['JHN.3.16'],
            'range' => ['1CO.13.4-7'],
            'long chapter' => ['PSA.119.176'],
        ]);

        it('rejects passages the provider does not accept without calling it', function (string $passage) {
            Http::fake();

            $this->getJson(($this->url)(passage: $passage))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['passage']);

            Http::assertNothingSent();
        })->with([
            'whole chapter' => ['JHN.3'],
            'scattered verses' => ['JHN.3.16,18'],
            'range ending before it starts' => ['JHN.3.16-14'],
            'range of one verse' => ['JHN.3.16-16'],
            'range across chapters' => ['JHN.14.31-15.2'],
            'lowercase book' => ['jhn.3.16'],
            'unknown book' => ['XYZ.1.1'],
            'verse zero' => ['JHN.3.0'],
            'human reference' => ['João 3:16'],
            'empty' => [''],
        ]);

        it('requires a passage and a language', function () {
            Http::fake();

            $this->getJson('/api/verse-images')
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['passage', 'language']);

            Http::assertNothingSent();
        });

        it('rejects a language that is not a version language', function (string $language) {
            Http::fake();

            $this->getJson(($this->url)(language: $language))
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['language']);

            Http::assertNothingSent();
        })->with(['pt', 'pt-BR', 'es']);
    });

    describe('rate limit', function () {
        it('allows a budget of requests per minute for each IP', function () {
            ($this->fakeImages)();

            for ($i = 0; $i < VerseImageRateLimit::MAX_ATTEMPTS_PER_MINUTE; $i++) {
                $this->getJson(($this->url)())->assertOk();
            }

            $this->getJson(($this->url)())
                ->assertTooManyRequests()
                ->assertJson(['message' => 'Too many requests. Please try again later.'])
                ->assertHeader('Retry-After');

            Http::assertSentCount(VerseImageRateLimit::MAX_ATTEMPTS_PER_MINUTE);
        });

        it('does not share the budget between IPs', function () {
            ($this->fakeImages)();

            for ($i = 0; $i < VerseImageRateLimit::MAX_ATTEMPTS_PER_MINUTE; $i++) {
                $this->withHeaders(['X-Forwarded-For' => '10.0.0.1'])->getJson(($this->url)());
            }

            $this->withHeaders(['X-Forwarded-For' => '10.0.0.2'])->getJson(($this->url)())->assertOk();
        });

        it('releases the IP after a minute', function () {
            ($this->fakeImages)();

            for ($i = 0; $i <= VerseImageRateLimit::MAX_ATTEMPTS_PER_MINUTE; $i++) {
                $this->getJson(($this->url)());
            }

            $this->travel(61)->seconds();

            $this->getJson(($this->url)())->assertOk();
        });
    });
});
