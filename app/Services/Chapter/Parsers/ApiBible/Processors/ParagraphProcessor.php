<?php

declare(strict_types=1);

namespace App\Services\Chapter\Parsers\ApiBible\Processors;

use App\Enums\VerseTitleTypeEnum;
use App\Services\Chapter\DTOs\VerseTitleDTO;
use App\Services\Chapter\Parsers\ApiBible\TitleBuffer;
use App\Services\Chapter\Parsers\ApiBible\ValueObjects\ParsingContext;
use App\Services\Chapter\Parsers\ApiBible\WarningCollector;
use App\Services\Version\Adapters\Usfm\UsfmMarkers;

class ParagraphProcessor
{
    private const string CHAPTER_LABEL_STYLE = 'cl';

    private const string BLANK_PARAGRAPH_STYLE = 'b';

    /**
     * Book-level main title markers (e.g. "João" at the top of chapter 1).
     * The book name is already exposed by the Book entity, so these are skipped silently.
     */
    private const array BOOK_TITLE_STYLES = ['mt', 'mt1', 'mt2', 'mt3', 'mt4', 'mte', 'mte1', 'mte2'];

    private const array SECTION_TITLE_STYLES = ['d', 's', 's1', 's2', 's3', 'qa', 'ms', 'ms1', 'ms2', 'ms3'];

    private const array SPEAKER_TITLE_STYLES = ['sp'];

    private const array REFERENCE_TITLE_STYLES = ['r', 'mr', 'sr'];

    private const string TABLE_CELL_SEPARATOR = ': ';

    /** Header cells are "th1", "th2"..., and body cells are "tc1", "tc2"... */
    private const string TABLE_HEADER_CELL_PREFIX = 'th';

    public function __construct(
        private readonly TitleBuffer $titleBuffer,
        private readonly ItemProcessor $itemProcessor,
        private readonly WarningCollector $warnings
    ) {}

    /**
     * @param  array<string, mixed>  $paragraph
     */
    public function process(array $paragraph, ParsingContext $baseContext): void
    {
        if (($paragraph['name'] ?? '') === 'table' && ($paragraph['type'] ?? '') === 'tag') {
            $this->processTable($paragraph['items'] ?? [], $baseContext);

            return;
        }

        if (! $this->isParagraphTag($paragraph)) {
            $name = $paragraph['name'] ?? '(no name)';
            $type = $paragraph['type'] ?? '(no type)';
            $this->warnings->add('ApiBibleContentParser: non-para content skipped (content may be lost).', [
                'context' => $baseContext->getContextKey(),
                'item_name' => $name,
                'item_type' => $type,
            ]);

            return;
        }

        $style = $paragraph['attrs']['style'] ?? '';
        $items = $paragraph['items'] ?? [];

        if ($style === self::CHAPTER_LABEL_STYLE) {
            $this->processChapterLabel($items, $baseContext, $style);

            return;
        }

        if (in_array($style, self::BOOK_TITLE_STYLES, true)) {
            return;
        }

        if ($this->isSectionTitle($style)) {
            $this->processSectionTitle($items, $baseContext);

            return;
        }

        if ($this->isSpeakerTitle($style)) {
            $this->processSpeakerTitle($items, $baseContext);

            return;
        }

        if ($this->isReferenceTitle($style)) {
            $this->processReferenceTitle($items, $baseContext);

            return;
        }

        // A blank paragraph with text is not expected, but is read as a regular one so the text is kept.
        if ($style === self::BLANK_PARAGRAPH_STYLE && ! $this->itemProcessor->hasText($items)) {
            $this->itemProcessor->addBlankLine();

            return;
        }

        // Empty markers (e.g. "ie", the end of a book introduction) have no text to lose.
        if ($style !== '' && ! $this->isKnownStyle($style) && $this->itemProcessor->hasText($items)) {
            $this->warnings->add('ApiBibleContentParser: unknown paragraph style, content may be lost.', [
                'context' => $baseContext->getContextKey(),
                'style' => $style,
            ]);
        }

        $isParagraphBreak = in_array($style, UsfmMarkers::PARAGRAPH_BREAK_MARKERS, true);

        $context = new ParsingContext(
            bookId: $baseContext->bookId,
            chapterNumber: $baseContext->chapterNumber,
            isParagraphBreak: $isParagraphBreak,
            isChapterLabel: false,
            paragraphStyle: $style
        );

        $this->itemProcessor->addParagraphStart();
        $this->itemProcessor->processItems($items, $context);
        $this->itemProcessor->addParagraphEnd();
    }

    /**
     * Reads each table row as a line of the verse, with its cells separated by a colon
     * (e.g. "Rúben: Elisur, filho de Sedeur"). Header rows become titles inside the verse.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function processTable(array $rows, ParsingContext $baseContext): void
    {
        $context = new ParsingContext(
            bookId: $baseContext->bookId,
            chapterNumber: $baseContext->chapterNumber,
            paragraphStyle: 'table'
        );

        $this->itemProcessor->addParagraphStart();

        foreach ($rows as $row) {
            if (($row['name'] ?? '') !== 'row') {
                $this->warnSkippedTableContent($row, $baseContext);

                continue;
            }

            $cells = $row['items'] ?? [];
            $items = $this->joinTableCells($cells);

            if ($this->isTableHeader($cells)) {
                $this->processTableHeader($items, $context);

                continue;
            }

            $this->itemProcessor->processItems($items, $context);
            $this->itemProcessor->addParagraphEnd();
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $cells
     * @return array<int, array<string, mixed>>
     */
    private function joinTableCells(array $cells): array
    {
        $items = [];

        foreach ($cells as $cell) {
            // Anything other than a cell goes through as is, so the item processor reports it.
            $cellItems = ($cell['name'] ?? '') === 'cell' ? $cell['items'] ?? [] : [$cell];

            if (! $this->itemProcessor->hasText($cellItems)) {
                continue;
            }

            if ($items !== []) {
                $items[] = ['type' => 'text', 'text' => self::TABLE_CELL_SEPARATOR];
            }

            array_push($items, ...$this->trimLastText($cellItems));
        }

        return $items;
    }

    /**
     * A row that opens a verse is never a header, because a title cannot hold the verse tag.
     *
     * @param  array<int, array<string, mixed>>  $cells
     */
    private function isTableHeader(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (! str_starts_with($cell['attrs']['style'] ?? '', self::TABLE_HEADER_CELL_PREFIX)
                || in_array('verse', array_column($cell['items'] ?? [], 'name'), true)) {
                return false;
            }
        }

        return $cells !== [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function processTableHeader(array $items, ParsingContext $context): void
    {
        $text = $this->itemProcessor->buildTitleTextWithNotePlaceholders($items, $context);

        if ($text !== '') {
            $this->itemProcessor->addTableHeader(new VerseTitleDTO($text, VerseTitleTypeEnum::TABLE_HEADER));
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function warnSkippedTableContent(array $item, ParsingContext $baseContext): void
    {
        if (! $this->itemProcessor->hasText([$item])) {
            return;
        }

        $this->warnings->add('ApiBibleContentParser: non-row table content skipped (content may be lost).', [
            'context' => $baseContext->getContextKey(),
            'item_name' => $item['name'] ?? '(no name)',
            'item_type' => $item['type'] ?? '(no type)',
        ]);
    }

    /**
     * Cells end with a space that would be left before the separator.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function trimLastText(array $items): array
    {
        $last = array_key_last($items);

        if ($last !== null && isset($items[$last]['text'])) {
            $items[$last]['text'] = rtrim($items[$last]['text']);
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $para
     */
    private function isParagraphTag(array $para): bool
    {
        return ($para['name'] ?? '') === 'para' && ($para['type'] ?? '') === 'tag';
    }

    private function isSectionTitle(string $style): bool
    {
        return in_array($style, self::SECTION_TITLE_STYLES, true);
    }

    private function isSpeakerTitle(string $style): bool
    {
        return in_array($style, self::SPEAKER_TITLE_STYLES, true);
    }

    private function isReferenceTitle(string $style): bool
    {
        return in_array($style, self::REFERENCE_TITLE_STYLES, true);
    }

    private function isKnownStyle(string $style): bool
    {
        return in_array($style, array_merge(
            [self::CHAPTER_LABEL_STYLE, self::BLANK_PARAGRAPH_STYLE],
            self::SECTION_TITLE_STYLES,
            self::SPEAKER_TITLE_STYLES,
            self::REFERENCE_TITLE_STYLES,
            UsfmMarkers::PARAGRAPH_BREAK_MARKERS
        ), true);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function processChapterLabel(array $items, ParsingContext $baseContext, string $style): void
    {
        $context = new ParsingContext(
            $baseContext->bookId,
            $baseContext->chapterNumber,
            false,
            true,
            $style
        );

        $this->itemProcessor->processItems($items, $context);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function processSectionTitle(array $items, ParsingContext $baseContext): void
    {
        $context = new ParsingContext(
            $baseContext->bookId,
            $baseContext->chapterNumber,
            false,
            false,
            ''
        );
        $text = $this->itemProcessor->buildTitleTextWithNotePlaceholders($items, $context);
        if ($text !== '') {
            $this->titleBuffer->add(new VerseTitleDTO($text, VerseTitleTypeEnum::SECTION));
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function processSpeakerTitle(array $items, ParsingContext $baseContext): void
    {
        $context = new ParsingContext(
            $baseContext->bookId,
            $baseContext->chapterNumber,
            false,
            false,
            'sp'
        );
        $text = $this->itemProcessor->buildTitleTextWithNotePlaceholders($items, $context);
        if ($text !== '') {
            $this->itemProcessor->addCustomTitle(new VerseTitleDTO($text, VerseTitleTypeEnum::SECTION));
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function processReferenceTitle(array $items, ParsingContext $baseContext): void
    {
        $context = new ParsingContext(
            $baseContext->bookId,
            $baseContext->chapterNumber,
            false,
            false,
            ''
        );
        $text = $this->itemProcessor->buildTitleTextWithNotePlaceholders($items, $context);
        if ($text !== '') {
            $this->titleBuffer->add(new VerseTitleDTO($text, VerseTitleTypeEnum::REFERENCE));
        }
    }
}
