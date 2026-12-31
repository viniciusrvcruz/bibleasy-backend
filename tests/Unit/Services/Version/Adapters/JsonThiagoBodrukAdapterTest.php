<?php

declare(strict_types=1);

use App\Exceptions\Version\VersionImportException;
use App\Services\Version\Adapters\JsonThiagoBodrukAdapter;
use App\Services\Version\DTOs\FileDTO;

describe('JsonThiagoBodrukAdapter', function () {
    beforeEach(function () {
        $this->adapter = new JsonThiagoBodrukAdapter;
    });

    it('adapts valid json to DTO', function () {
        $json = json_encode([
            ['name' => 'Gênesis', 'chapters' => [['Verse 1', 'Verse 2']]],
        ], JSON_THROW_ON_ERROR);

        $files = [
            new FileDTO(
                content: $json,
                fileName: 'bible.json',
                extension: 'json'
            ),
        ];

        $result = $this->adapter->adapt($files);

        expect($result->books)->toHaveCount(1)
            ->and($result->books[0]->chapters)->toHaveCount(1)
            ->and($result->books[0]->chapters[0]->verses)->toHaveCount(2)
            ->and($result->books[0]->chapters[0]->verses[0]->number)->toBe(1)
            ->and($result->books[0]->chapters[0]->verses[0]->text)->toBe('Verse 1')
            ->and($result->books[0]->name)->toBe('Gênesis')
            ->and($result->books[0]->abbreviation->value)->toBe('gen');
    });

    it('removes BOM from content', function () {
        $bom = pack('H*', 'EFBBBF');
        $json = $bom.json_encode([['name' => 'Gênesis', 'chapters' => [['Verse']]]], JSON_THROW_ON_ERROR);

        $files = [
            new FileDTO(
                content: $json,
                fileName: 'bible.json',
                extension: 'json'
            ),
        ];

        $result = $this->adapter->adapt($files);

        expect($result->books)->toHaveCount(1)
            ->and($result->books[0]->name)->toBe('Gênesis');
    });

    it('throws exception for empty files array', function () {
        $this->adapter->adapt([]);
    })->throws(VersionImportException::class, 'At least one file is required');

    it('throws exception for non-json file extension', function () {
        $json = json_encode([['name' => 'Gênesis', 'chapters' => [['Verse']]]], JSON_THROW_ON_ERROR);

        $files = [
            new FileDTO(
                content: $json,
                fileName: 'bible.txt',
                extension: 'txt'
            ),
        ];

        $this->adapter->adapt($files);
    })->throws(VersionImportException::class, 'File must have .json extension');

    it('throws exception for missing book name', function () {
        $json = json_encode([['chapters' => [['Verse']]]], JSON_THROW_ON_ERROR);

        $files = [
            new FileDTO(
                content: $json,
                fileName: 'bible.json',
                extension: 'json'
            ),
        ];

        $this->adapter->adapt($files);
    })->throws(VersionImportException::class, "Book 0 must have a 'name' attribute");

    it('throws exception for invalid json', function () {
        $files = [
            new FileDTO(
                content: '{"invalid": "structure"}',
                fileName: 'bible.json',
                extension: 'json'
            ),
        ];

        $this->adapter->adapt($files);
    })->throws(VersionImportException::class);

    it('throws exception for malformed json', function () {
        $files = [
            new FileDTO(
                content: 'not json at all',
                fileName: 'bible.json',
                extension: 'json'
            ),
        ];

        $this->adapter->adapt($files);
    })->throws(VersionImportException::class);

    it('throws exception for book without chapters array', function () {
        $json = json_encode([['name' => 'Gênesis', 'invalid' => 'structure']], JSON_THROW_ON_ERROR);

        $files = [
            new FileDTO(
                content: $json,
                fileName: 'bible.json',
                extension: 'json'
            ),
        ];

        $this->adapter->adapt($files);
    })->throws(VersionImportException::class, 'must be an array of chapters');

    it('throws exception for non-array chapter', function () {
        $json = json_encode([['name' => 'Gênesis', 'chapters' => ['not an array']]], JSON_THROW_ON_ERROR);

        $files = [
            new FileDTO(
                content: $json,
                fileName: 'bible.json',
                extension: 'json'
            ),
        ];

        $this->adapter->adapt($files);
    })->throws(VersionImportException::class, 'must be an array');

    it('throws exception for non-string verse', function () {
        $json = json_encode([['name' => 'Gênesis', 'chapters' => [[123]]]], JSON_THROW_ON_ERROR);

        $files = [
            new FileDTO(
                content: $json,
                fileName: 'bible.json',
                extension: 'json'
            ),
        ];

        $this->adapter->adapt($files);
    })->throws(VersionImportException::class, 'must be a string');
});
