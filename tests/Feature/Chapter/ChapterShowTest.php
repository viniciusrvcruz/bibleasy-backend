<?php

declare(strict_types=1);

use App\Enums\BookAbbreviationEnum;
use App\Enums\VersionTextSourceEnum;
use App\Models\Book;
use App\Models\Chapter;
use App\Models\Verse;
use App\Models\Version;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Facades\Http;

describe('Chapter Show', function () {
    it('returns a chapter with verses', function () {
        $version = Version::factory()->create();
        $book = Book::factory()->create([
            'version_id' => $version->id,
            'abbreviation' => BookAbbreviationEnum::GEN,
            'name' => BookAbbreviationEnum::GEN->value,
        ]);
        $chapter = Chapter::factory()->create([
            'number' => 1,
            'book_id' => $book->id,
        ]);
        // Explicit numbers: random ones can collide on the (chapter_id, number) unique index.
        Verse::factory()
            ->count(3)
            ->sequence(fn (Sequence $sequence): array => ['number' => $sequence->index + 1])
            ->create(['chapter_id' => $chapter->id]);

        $response = $this->getJson("/api/versions/{$version->id}/books/{$book->abbreviation->value}/chapters/1");

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'number',
            'book' => ['name', 'abbreviation'],
            'verses' => [['number', 'number_end', 'prefix', 'text', 'titles', 'references']],
        ]);
        $response->assertJsonPath('number', 1);
        $response->assertJsonPath('book.name', BookAbbreviationEnum::GEN->value);
        $response->assertJsonPath('book.abbreviation', 'gen');
        $response->assertJsonPath('tracking', null);
    });

    it('returns the view tracking required by the chapter source', function () {
        $version = Version::factory()->create([
            'text_source' => VersionTextSourceEnum::API_BIBLE,
            'external_version_id' => 'bible-id',
        ]);
        $book = Book::factory()->create([
            'version_id' => $version->id,
            'abbreviation' => BookAbbreviationEnum::JHN,
        ]);
        Chapter::factory()->create(['number' => 3, 'book_id' => $book->id]);

        config(['services.api_bible.key' => 'test-key', 'services.api_bible.base_url' => 'https://rest.api.bible/v1']);
        Http::fake(['*' => Http::response([
            'data' => ['content' => [], 'bookId' => 'JHN', 'number' => '3'],
            'meta' => ['fumsToken' => 'fums-token-123'],
        ], 200)]);

        $response = $this->getJson("/api/versions/{$version->id}/books/jhn/chapters/3");

        $response->assertStatus(200);
        $response->assertJsonPath('tracking', [
            'provider' => 'fums',
            'token' => 'fums-token-123',
        ]);
    });

    it('returns 404 when chapter does not exist', function () {
        $version = Version::factory()->create();
        $book = BookAbbreviationEnum::GEN;

        $response = $this->getJson("/api/versions/{$version->id}/books/gen/chapters/999");

        $response->assertStatus(404);
    });
});
