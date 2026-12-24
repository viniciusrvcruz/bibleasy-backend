<?php

declare(strict_types=1);

namespace App\Services\Chapter\Parsers\ApiBible\Builders;

use App\Services\Chapter\DTOs\VerseReferenceResponseDTO;
use App\Services\Chapter\DTOs\VerseTitleDTO;

class VerseBuilder
{
    /** @var array<VerseTitleDTO> */
    public array $titles = [];

    /** @var array<VerseReferenceResponseDTO> */
    public array $references = [];

    public string $text = '';

    public string $refPrefix = '';

    /** Last verse of a group shown as a single block (e.g. 16 in "5-16"). */
    public ?int $numberEnd = null;

    /** Text shown before the verse number. */
    public ?string $prefix = null;

    private int $slugCount = 0;

    private int $titleSlugCount = 0;

    public function addTitle(VerseTitleDTO $title): void
    {
        $this->titles[] = $title;
    }

    public function addReference(VerseReferenceResponseDTO $reference): void
    {
        $this->references[] = $reference;
    }

    public function appendText(string $text): void
    {
        $this->text .= $text;
    }

    public function appendRefPrefix(string $text): void
    {
        $this->refPrefix .= $text;
    }

    public function nextSlug(): string
    {
        return (string) ++$this->slugCount;
    }

    public function nextTitleSlug(): string
    {
        return (string) ++$this->titleSlugCount;
    }

    public function hasContent(): bool
    {
        return $this->text !== '' || $this->refPrefix !== '';
    }

    public function getFullText(): string
    {
        return $this->refPrefix.$this->text;
    }
}
