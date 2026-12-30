<?php

declare(strict_types=1);

namespace App\Services\Chapter\Parsers\ApiBible\Processors;

use App\Enums\VerseTitlePositionEnum;
use App\Services\Chapter\DTOs\VerseReferenceResponseDTO;
use App\Services\Chapter\DTOs\VerseTitleDTO;
use App\Services\Chapter\Parsers\ApiBible\Builders\ChapterVerseBuilder;
use App\Services\Chapter\Parsers\ApiBible\Builders\VerseBuilder;
use App\Services\Chapter\Parsers\ApiBible\Enums\ItemTypeEnum;
use App\Services\Chapter\Parsers\ApiBible\TitleBuffer;
use App\Services\Chapter\Parsers\ApiBible\ValueObjects\ParsingContext;
use App\Services\Chapter\Parsers\ApiBible\WarningCollector;

class ItemProcessor
{
    private const array NOTE_STYLES = ['f', 'fe', 'x', 'ef', 'ex'];

    private const array NOTE_CONTENT_STYLES = ['ft', 'fqa', 'xt', 'fr', 'fq', 'fv', 'fk', 'xk', 'xq'];

    /** Verse where a cross reference is (e.g. "5.4"). Redundant next to the verse, and also dropped by the USFM import. */
    private const string NOTE_ORIGIN_STYLE = 'xo';

    /** Hebrew letter of an acrostic poem (e.g. "Bete —" in Lamentations). */
    private const string ACROSTIC_LETTER_STYLE = 'qac';

    /** Matches "5" and grouped verses such as "5-16". */
    private const string VERSE_NUMBER_PATTERN = '/^(?<first>\d+)(?:-(?<last>\d+))?$/';

    private const string PLACEHOLDER_FORMAT = '{{%s}}';

    private const string TITLE_PLACEHOLDER_FORMAT = '[[%s]]';

    private const int LOG_TRUNCATE_LENGTH = 50;

    private ?int $currentVerseNumber = null;

    /** @var array<int, bool> */
    private array $verseReceivedContentThisPara = [];

    private bool $isFirstTextInParagraph = false;

    private ?int $lastVerseInParagraph = null;

    public function __construct(
        private readonly ChapterVerseBuilder $builder,
        private readonly TitleBuffer $titleBuffer,
        private readonly WarningCollector $warnings
    ) {}

    public function addParagraphStart(): void
    {
        $this->isFirstTextInParagraph = true;
    }

    public function addParagraphEnd(): void
    {
        if ($this->lastVerseInParagraph !== null) {
            $verseData = $this->builder->getOrCreate($this->lastVerseInParagraph);
            if (! str_ends_with($verseData->getFullText(), "\n")) {
                $verseData->appendText("\n");
            }
            $this->lastVerseInParagraph = null;
        }
    }

    /**
     * Appends a newline to the last verse that has content (e.g. for blank paragraph style "b").
     */
    public function addBlankLine(): void
    {
        $verseNumber = $this->builder->getLastVerseNumberWithContent();
        if ($verseNumber !== null) {
            $this->builder->getOrCreate($verseNumber)->appendText("\n");
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function processItems(array $items, ParsingContext $context): void
    {
        $this->verseReceivedContentThisPara = [];
        $items = array_values($items);

        for ($index = 0; $index < count($items); $index++) {
            $item = $items[$index];
            $verseIndex = $this->findVerseOpenedByAcrosticLetter($items, $index);

            if ($verseIndex !== null) {
                $prefix = trim($this->extractTextFromItems($item['items'] ?? [], $context));
                $this->handleVerse($items[$verseIndex], $context, $prefix);
                $index = $verseIndex;

                continue;
            }

            $itemType = ItemTypeEnum::fromItem($item);

            match ($itemType) {
                ItemTypeEnum::VERSE => $this->handleVerse($item, $context),
                ItemTypeEnum::TEXT => $this->handleText($item, $context),
                ItemTypeEnum::NOTE => $this->handleNote($item, $context),
                ItemTypeEnum::CHAR => $this->handleChar($item, $context),
                ItemTypeEnum::UNKNOWN => $this->handleUnknown($item, $context),
            };
        }
    }

    /**
     * Extracts text from nested items. Only text, char and ref are supported: any other
     * item with text (e.g. a note or a verse tag inside a char) is reported, never dropped silently.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function extractTextFromItems(array $items, ParsingContext $context): string
    {
        $parts = [];
        foreach ($items as $item) {
            $name = $item['name'] ?? '';
            $type = $item['type'] ?? '';

            if ($type === 'text') {
                $parts[] = $item['text'] ?? '';

                continue;
            }

            if (($name === 'char' || $name === 'ref') && $type === 'tag') {
                $parts[] = $this->extractTextFromItems($item['items'] ?? [], $context);

                continue;
            }

            if ($this->hasText([$item])) {
                $this->warnings->add('ApiBibleContentParser: unhandled nested item skipped (content may be lost).', [
                    'context' => $context->getContextKey(),
                    'paragraph_style' => $context->paragraphStyle,
                    'item_name' => $name,
                    'item_type' => $type,
                ]);
            }
        }

        return implode('', $parts);
    }

    /**
     * Whether any item, at any depth and of any type, has visible text.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function hasText(array $items): bool
    {
        foreach ($items as $item) {
            if (trim((string) ($item['text'] ?? '')) !== '' || $this->hasText($item['items'] ?? [])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Builds section/reference title text from items, processing notes as placeholders (e.g. {{1}})
     * and adding the note content as references to the verse indicated by the note's verseId.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function buildTitleTextWithNotePlaceholders(array $items, ParsingContext $context): string
    {
        $result = '';
        foreach ($items as $item) {
            $itemType = ItemTypeEnum::fromItem($item);
            if ($itemType === ItemTypeEnum::TEXT) {
                $result .= $item['text'] ?? '';

                continue;
            }
            if ($itemType === ItemTypeEnum::NOTE) {
                $placeholder = $this->processNoteForTitle($item, $context);
                $result .= $placeholder ?? '';

                continue;
            }
            $result .= $this->extractTextFromItems([$item], $context);
        }

        return $result;
    }

    /**
     * Processes a note item inside a title paragraph: adds the reference to the verse from note's verseId,
     * returns the placeholder string (e.g. "{{1}}") to be inserted in the title text.
     *
     * @param  array<string, mixed>  $noteItem
     */
    public function processNoteForTitle(array $noteItem, ParsingContext $context): ?string
    {
        $verseId = $noteItem['attrs']['verseId'] ?? null;
        $noteStyle = $noteItem['attrs']['style'] ?? '';

        if (! in_array($noteStyle, self::NOTE_STYLES, true) || $verseId === null) {
            $this->warnings->add('ApiBibleContentParser: note in title skipped (unknown style or missing verseId).', [
                'context' => $context->getContextKey(),
                'note_style' => $noteStyle,
                'verse_id' => $verseId,
            ]);

            return null;
        }

        // Use current verse so the reference is on the same verse that receives the title with the placeholder
        $verseNumber = $this->currentVerseNumber ?? $this->parseVerseNumber($verseId, $context);
        if ($verseNumber === null) {
            $this->warnings->add('ApiBibleContentParser: note in title skipped (no verse number available).', [
                'context' => $context->getContextKey(),
                'verse_id' => $verseId,
            ]);

            return null;
        }

        $noteText = $this->extractNoteText($noteItem['items'] ?? [], $context);
        if ($noteText === '') {
            $this->warnings->add('ApiBibleContentParser: note in title skipped (empty note content).', [
                'context' => $context->getContextKey(),
                'verse_id' => $verseId,
                'note_style' => $noteStyle,
            ]);

            return null;
        }

        $verseData = $this->builder->getOrCreate($verseNumber);
        $slug = $verseData->nextSlug();
        $verseData->addReference(new VerseReferenceResponseDTO($slug, $noteText));

        return sprintf(self::PLACEHOLDER_FORMAT, $slug);
    }

    /**
     * Buffers a speaker/custom title so it can later be flushed as CUSTOM (inline within
     * the same verse) or as END/START when a different verse boundary is reached.
     */
    public function addCustomTitle(VerseTitleDTO $title): void
    {
        $this->titleBuffer->add($title);
    }

    /**
     * Adds a table header as an inline title of the current verse, right above the table rows.
     * Before the first verse there is no text to place it in, so it is buffered like any other title.
     */
    public function addTableHeader(VerseTitleDTO $title): void
    {
        if ($this->currentVerseNumber === null) {
            $this->titleBuffer->add($title);

            return;
        }

        $this->flushTitlesAsCustom($this->titleBuffer->flush(), $this->currentVerseNumber);

        $verseData = $this->builder->getOrCreate($this->currentVerseNumber);
        if ($verseData->hasContent() && ! str_ends_with($verseData->getFullText(), "\n")) {
            $verseData->appendText("\n");
        }

        $verseData->appendText($this->addInlineTitle($verseData, $title));
        // The title already breaks the line, so the first row must not add another break.
        $this->isFirstTextInParagraph = false;
    }

    /**
     * Flushes buffered titles as custom inline titles (position CUSTOM with [[slug]] placeholder)
     * on the given verse.
     *
     * @param  array<VerseTitleDTO>  $titles
     */
    private function flushTitlesAsCustom(array $titles, int $verseNumber): void
    {
        $verseData = $this->builder->getOrCreate($verseNumber);
        foreach ($titles as $title) {
            $verseData->appendText("\n".$this->addInlineTitle($verseData, $title));
        }
    }

    /**
     * Adds the title to the verse and returns the placeholder that marks its place in the text.
     */
    private function addInlineTitle(VerseBuilder $verseData, VerseTitleDTO $title): string
    {
        $slug = $verseData->nextTitleSlug();
        $verseData->addTitle(new VerseTitleDTO($title->text, $title->type, VerseTitlePositionEnum::CUSTOM, $slug));

        return sprintf(self::TITLE_PLACEHOLDER_FORMAT, $slug);
    }

    /**
     * Adds titles to the given verse with the specified position (start or end of verse).
     *
     * @param  array<VerseTitleDTO>  $titles
     */
    public function addTitlesToVerse(array $titles, int $verseNumber, VerseTitlePositionEnum $position): void
    {
        $verseData = $this->builder->getOrCreate($verseNumber);
        foreach ($titles as $title) {
            $verseData->addTitle(new VerseTitleDTO($title->text, $title->type, $position));
        }
    }

    /**
     * Returns the index of the verse tag that follows an acrostic letter, skipping the space between them.
     * Api.Bible attributes both to the previous verse, although the letter introduces the next one.
     * Null when the item is not an acrostic letter or when the letter is inside the verse itself.
     *
     * @param  list<array<string, mixed>>  $items
     */
    private function findVerseOpenedByAcrosticLetter(array $items, int $index): ?int
    {
        if (ItemTypeEnum::fromItem($items[$index]) !== ItemTypeEnum::CHAR
            || ($items[$index]['attrs']['style'] ?? '') !== self::ACROSTIC_LETTER_STYLE) {
            return null;
        }

        for ($next = $index + 1; $next < count($items); $next++) {
            $itemType = ItemTypeEnum::fromItem($items[$next]);

            if ($itemType === ItemTypeEnum::VERSE) {
                return $next;
            }

            if ($itemType !== ItemTypeEnum::TEXT || trim($items[$next]['text'] ?? '') !== '') {
                return null;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function handleVerse(array $item, ParsingContext $context, string $prefix = ''): void
    {
        $rawNumber = $item['attrs']['number'] ?? null;
        $matches = [];

        if (preg_match(self::VERSE_NUMBER_PATTERN, (string) $rawNumber, $matches) !== 1) {
            $this->warnings->add('ApiBibleContentParser: verse tag ignored (missing or invalid number).', [
                'context' => $context->getContextKey(),
                'verse_attrs_number' => $rawNumber,
            ]);

            return;
        }

        $verseNumber = (int) $matches['first'];

        $flushedTitles = $this->titleBuffer->flush();
        if ($flushedTitles !== []) {
            // Titles that appear before the first verse go to current verse as start; titles that appear
            // after a verse go to the previous verse as end.
            if ($this->currentVerseNumber !== null) {
                $this->addTitlesToVerse($flushedTitles, $this->currentVerseNumber, VerseTitlePositionEnum::END);
            } else {
                $this->addTitlesToVerse($flushedTitles, $verseNumber, VerseTitlePositionEnum::START);
            }
        }

        if (isset($matches['last'])) {
            $this->builder->getOrCreate($verseNumber)->numberEnd = (int) $matches['last'];
        }

        if ($prefix !== '') {
            $this->builder->getOrCreate($verseNumber)->prefix = $prefix;
        }

        $this->currentVerseNumber = $verseNumber;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function handleText(array $item, ParsingContext $context): void
    {
        $verseId = $item['attrs']['verseId'] ?? null;
        $text = $item['text'] ?? '';

        if ($context->isChapterLabel) {
            // Chapter label text is intentionally not added to verse content; do not warn.
            return;
        }

        if ($text === '') {
            return;
        }

        $verseNumber = $this->resolveVerseNumber($verseId, $context);
        if ($verseNumber === null) {
            $this->warnSkippedText($text, $context);

            return;
        }

        $verseData = $this->builder->getOrCreate($verseNumber);
        $this->maybePrependParagraphBreak($verseData, $verseNumber, $context);

        // Buffered titles that appear mid-verse (e.g. speaker titles "sp") become
        // custom inline titles with [[slug]] placeholders in the verse text.
        if (! $this->titleBuffer->isEmpty() && $this->currentVerseNumber === $verseNumber) {
            $this->flushTitlesAsCustom($this->titleBuffer->flush(), $verseNumber);
        }

        // Only add newline before this segment when it's the first text in this paragraph
        // and the verse already has content from a previous paragraph (without trailing newline).
        if ($this->isFirstTextInParagraph && $verseData->hasContent() && ! str_ends_with($verseData->getFullText(), "\n")) {
            $verseData->appendText("\n");
        }
        $this->isFirstTextInParagraph = false;

        $this->verseReceivedContentThisPara[$verseNumber] = true;
        $verseData->appendText($text);
        $this->currentVerseNumber = $verseNumber;
        $this->lastVerseInParagraph = $verseNumber;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function handleNote(array $item, ParsingContext $context): void
    {
        $verseId = $item['attrs']['verseId'] ?? null;
        $noteStyle = $item['attrs']['style'] ?? '';

        if (! in_array($noteStyle, self::NOTE_STYLES, true) || $verseId === null) {
            $this->warnings->add('ApiBibleContentParser: note skipped (unknown style or missing verseId).', [
                'context' => $context->getContextKey(),
                'paragraph_style' => $context->paragraphStyle,
                'note_style' => $noteStyle,
                'verse_id' => $verseId,
            ]);

            return;
        }

        $verseNumber = $this->parseVerseNumber($verseId, $context);
        if ($verseNumber === null) {
            $this->warnings->add('ApiBibleContentParser: note skipped (verseId does not match chapter).', [
                'context' => $context->getContextKey(),
                'paragraph_style' => $context->paragraphStyle,
                'verse_id' => $verseId,
            ]);

            return;
        }

        $noteText = $this->extractNoteText($item['items'] ?? [], $context);
        if ($noteText === '') {
            $this->warnings->add('ApiBibleContentParser: note skipped (empty note content).', [
                'context' => $context->getContextKey(),
                'paragraph_style' => $context->paragraphStyle,
                'verse_id' => $verseId,
                'verse_number' => $verseNumber,
                'note_style' => $noteStyle,
            ]);

            return;
        }

        $verseData = $this->builder->getOrCreate($verseNumber);
        $slug = $verseData->nextSlug();
        $verseData->addReference(new VerseReferenceResponseDTO($slug, $noteText));

        $placeholder = sprintf(self::PLACEHOLDER_FORMAT, $slug);
        if ($context->isChapterLabel) {
            $verseData->appendRefPrefix($placeholder);
        } else {
            $verseData->appendText($placeholder);
            $this->isFirstTextInParagraph = false;
            $this->lastVerseInParagraph = $verseNumber;
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function handleChar(array $item, ParsingContext $context): void
    {
        if (! $context->isChapterLabel && $this->currentVerseNumber !== null) {
            $verseData = $this->builder->getOrCreate($this->currentVerseNumber);
            $this->maybePrependParagraphBreak($verseData, $this->currentVerseNumber, $context);
            $this->verseReceivedContentThisPara[$this->currentVerseNumber] = true;

            $text = $this->extractTextFromItems($item['items'] ?? [], $context);
            if ($text !== '') {
                $verseData->appendText($text);
                $this->lastVerseInParagraph = $this->currentVerseNumber;
                // So the next item (e.g. text) in the same paragraph is not treated as "first" and won't get an extra \n.
                $this->isFirstTextInParagraph = false;
            }

            return;
        }

        $skippedText = $this->extractTextFromItems($item['items'] ?? [], $context);
        if ($skippedText !== '') {
            $reason = $context->isChapterLabel
                ? 'character content in chapter label paragraph (not inside a note)'
                : 'no current verse';

            $this->warnings->add('ApiBibleContentParser: character content skipped.', [
                'context' => $context->getContextKey(),
                'paragraph_style' => $context->paragraphStyle,
                'reason' => $reason,
                'text_snippet' => $this->truncate($skippedText),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function handleUnknown(array $item, ParsingContext $context): void
    {
        $itemName = $item['name'] ?? '(no name)';
        $itemType = $item['type'] ?? '(no type)';
        $hasNestedItems = ! empty($item['items']) && is_array($item['items']);
        $hasText = trim((string) ($item['text'] ?? '')) !== '';

        if ($itemType !== 'tag' && ! $hasNestedItems) {
            if ($hasText) {
                $this->warnings->add('ApiBibleContentParser: unhandled text item skipped (content may be lost).', [
                    'context' => $context->getContextKey(),
                    'paragraph_style' => $context->paragraphStyle,
                    'item_name' => $itemName,
                    'text_snippet' => $this->truncate($item['text'] ?? ''),
                ]);
            }

            return;
        }

        $this->warnings->add('ApiBibleContentParser: unhandled item type, content may be lost.', [
            'context' => $context->getContextKey(),
            'paragraph_style' => $context->paragraphStyle,
            'item_name' => $itemName,
            'item_type' => $itemType,
            'has_nested_items' => $hasNestedItems,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $noteItems
     */
    private function extractNoteText(array $noteItems, ParsingContext $context): string
    {
        $result = '';
        foreach ($noteItems as $item) {
            if (($item['name'] ?? '') === 'char' && ($item['type'] ?? '') === 'tag') {
                $style = $item['attrs']['style'] ?? '';
                $text = $this->extractTextFromItems($item['items'] ?? [], $context);

                if (in_array($style, self::NOTE_CONTENT_STYLES, true)) {
                    $result .= $text;
                } elseif ($text !== '' && $style !== self::NOTE_ORIGIN_STYLE) {
                    $this->warnings->add('ApiBibleContentParser: note char style not used for reference text (add to NOTE_CONTENT_STYLES if needed).', [
                        'context' => $context->getContextKey(),
                        'char_style' => $style,
                        'text_snippet' => $this->truncate($text),
                    ]);
                }

                continue;
            }

            // Direct text nodes inside note are included in note content
            if (($item['type'] ?? '') === 'text') {
                $result .= (string) ($item['text'] ?? '');

                continue;
            }

            $skippedText = $this->extractTextFromItems($item['items'] ?? [], $context);
            if ($skippedText !== '') {
                $this->warnings->add('ApiBibleContentParser: note content skipped (not a char tag; add handling if needed).', [
                    'context' => $context->getContextKey(),
                    'item_name' => $item['name'] ?? '(no name)',
                    'item_type' => $item['type'] ?? '(no type)',
                    'text_snippet' => $this->truncate($skippedText),
                ]);
            }
        }

        return trim($result);
    }

    /**
     * Resolves the verse number from verseId attribute, falling back to currentVerseNumber
     * when verseId is absent (common in poetry/indented paragraphs like qm1, qm2, pi1).
     */
    private function resolveVerseNumber(?string $verseId, ParsingContext $context): ?int
    {
        if ($verseId !== null) {
            return $this->parseVerseNumber($verseId, $context);
        }

        return $this->currentVerseNumber;
    }

    private function parseVerseNumber(string $verseId, ParsingContext $context): ?int
    {
        $prefix = "{$context->bookId}.{$context->chapterNumber}.";
        if (! str_starts_with($verseId, $prefix)) {
            return null;
        }

        // Grouped verses ("NUM.1.5-NUM.1.16") are identified by the first one
        $num = explode('-', substr($verseId, strlen($prefix)))[0];

        return is_numeric($num) ? (int) $num : null;
    }

    private function maybePrependParagraphBreak(VerseBuilder $verseData, int $verseNumber, ParsingContext $context): void
    {
        if (! $context->isParagraphBreak || ! $verseData->hasContent()) {
            return;
        }

        if ($this->verseReceivedContentThisPara[$verseNumber] ?? false) {
            return;
        }

        if (! str_ends_with($verseData->getFullText(), "\n")) {
            $verseData->appendText("\n");
        }
    }

    private function warnSkippedText(string $text, ParsingContext $context): void
    {
        if ($text === '') {
            return;
        }

        $this->warnings->add('ApiBibleContentParser: text skipped.', [
            'context' => $context->getContextKey(),
            'paragraph_style' => $context->paragraphStyle,
            'reason' => 'no verseId and no current verse number available',
            'text_snippet' => $this->truncate($text),
        ]);
    }

    private function truncate(string $text, int $maxLength = self::LOG_TRUNCATE_LENGTH): string
    {
        $text = trim($text);
        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        return mb_substr($text, 0, $maxLength).'…';
    }
}
