<?php

declare(strict_types=1);

namespace App\Services\Chapter\Parsers;

use App\Enums\VerseTitlePositionEnum;
use App\Services\Chapter\DTOs\VerseResponseDTO;
use App\Services\Chapter\Parsers\ApiBible\Builders\ChapterVerseBuilder;
use App\Services\Chapter\Parsers\ApiBible\Processors\ItemProcessor;
use App\Services\Chapter\Parsers\ApiBible\Processors\ParagraphProcessor;
use App\Services\Chapter\Parsers\ApiBible\TitleBuffer;
use App\Services\Chapter\Parsers\ApiBible\ValueObjects\ParsingContext;
use App\Services\Chapter\Parsers\ApiBible\WarningCollector;
use App\Services\Chapter\Validators\ReferenceSlugValidator;
use Illuminate\Support\Collection;

/**
 * Parses api.bible chapter content array into verse DTOs.
 * Refactored version following SOLID principles with separated concerns.
 */
class ApiBibleContentParser
{
    private readonly ItemProcessor $itemProcessor;

    private readonly ParagraphProcessor $paragraphProcessor;

    public function __construct(
        private readonly WarningCollector $warnings,
        private readonly TitleBuffer $titleBuffer,
        private readonly ChapterVerseBuilder $builder,
        private readonly ReferenceSlugValidator $referenceSlugValidator
    ) {
        $this->itemProcessor = new ItemProcessor($this->builder, $this->titleBuffer, $this->warnings);
        $this->paragraphProcessor = new ParagraphProcessor($this->titleBuffer, $this->itemProcessor, $this->warnings);
    }

    /**
     * @param  array<int, array<string, mixed>>  $content
     * @return Collection<int, VerseResponseDTO>
     */
    public function parse(array $content, string $bookId, string $chapterNumber, string $versionAbbreviation): Collection
    {
        $this->warnings->setVersionAbbreviation($versionAbbreviation);

        $context = new ParsingContext($bookId, $chapterNumber);

        foreach ($content as $paragraph) {
            $this->paragraphProcessor->process($paragraph, $context);
        }

        // Flush any remaining titles to the last verse as end
        $lastVerseNumber = $this->builder->getLastVerseNumberWithContent();
        if ($lastVerseNumber !== null && ! $this->titleBuffer->isEmpty()) {
            $this->itemProcessor->addTitlesToVerse(
                $this->titleBuffer->flush(),
                $lastVerseNumber,
                VerseTitlePositionEnum::END
            );
        }

        foreach ($this->titleBuffer->flush() as $title) {
            $this->warnings->add('ApiBibleContentParser: title skipped (chapter has no verse to attach it to).', [
                'context' => $context->getContextKey(),
                'title_text' => $title->text,
            ]);
        }

        $verses = $this->builder->build();

        $this->collectReferenceSlugWarnings($verses, $bookId, $chapterNumber);
        $this->warnings->flush();

        return $verses;
    }

    /**
     * Collects reference-slug validation warnings and adds them to the warning collector.
     *
     * @param  Collection<int, VerseResponseDTO>  $verses
     */
    private function collectReferenceSlugWarnings(Collection $verses, string $bookId, string $chapterNumber): void
    {
        foreach ($this->referenceSlugValidator->getWarnings($verses, $bookId, $chapterNumber) as $warning) {
            $this->warnings->add($warning['message'], $warning['context']);
        }
    }
}
