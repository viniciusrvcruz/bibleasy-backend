<?php

declare(strict_types=1);

use App\Enums\VerseTitlePositionEnum;
use App\Enums\VerseTitleTypeEnum;
use App\Services\Chapter\Parsers\ApiBibleContentParser;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

describe('ApiBibleContentParser', function () {
    it('extracts verses with section title and reference from cl', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'cl'],
                'items' => [
                    ['text' => 'Salmo 119 ', 'type' => 'text'],
                    [
                        'name' => 'note',
                        'type' => 'tag',
                        'attrs' => ['style' => 'f', 'verseId' => 'PSA.119.1'],
                        'items' => [
                            [
                                'name' => 'char',
                                'type' => 'tag',
                                'attrs' => ['style' => 'ft'],
                                'items' => [['text' => 'O salmo 119 é um poema organizado em ordem alfabética, no hebraico.', 'type' => 'text']],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'd'],
                'items' => [['text' => 'Álef', 'type' => 'text']],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q1'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '1', 'style' => 'v'], 'items' => [['text' => '1', 'type' => 'text']]],
                    ['text' => 'Como são felizes os que andam', 'type' => 'text', 'attrs' => ['verseId' => 'PSA.119.1']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q2'],
                'items' => [
                    ['text' => "em caminhos irrepreensíveis,\nque vivem conforme a lei do Senhor!", 'type' => 'text', 'attrs' => ['verseId' => 'PSA.119.1']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'PSA', '119', 'DEV');

        expect($verses)->toHaveCount(1);
        $v1 = $verses->firstOrFail();
        expect($v1->number)->toBe(1)
            ->and($v1->titles)->toHaveCount(1)
            ->and($v1->titles->firstOrFail()->text)->toBe('Álef')
            ->and($v1->titles->firstOrFail()->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v1->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::START)
            ->and($v1->references)->toHaveCount(1)
            ->and($v1->references->firstOrFail()->slug)->toBe('1')
            ->and($v1->references->firstOrFail()->text)->toContain('poema organizado')
            ->and($v1->text)->toStartWith('{{1}}')
            ->and($v1->text)->toContain('Como são felizes os que andam');
    });

    it('inserts newline between paragraph breaks for same verse', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q1'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '1', 'style' => 'v'], 'items' => []],
                    ['text' => 'First line', 'type' => 'text', 'attrs' => ['verseId' => 'PSA.119.1']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q2'],
                'items' => [
                    ['text' => 'Second line', 'type' => 'text', 'attrs' => ['verseId' => 'PSA.119.1']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'PSA', '119', 'DEV');

        expect($verses->firstOrFail()->text)->toContain("\n")
            ->and($verses->firstOrFail()->text)->toContain('First line')
            ->and($verses->firstOrFail()->text)->toContain('Second line');
    });

    it('extracts note inside section title and adds placeholder to title and reference to verse', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'd'],
                'items' => [
                    ['text' => 'Cântico ', 'type' => 'text'],
                    [
                        'name' => 'note',
                        'type' => 'tag',
                        'attrs' => ['style' => 'f', 'verseId' => 'PSA.120.1'],
                        'items' => [
                            [
                                'name' => 'char',
                                'type' => 'tag',
                                'attrs' => ['style' => 'ft'],
                                'items' => [['text' => 'Ou dos Degraus; também nos Sal 121.1 a Sal 134.1.', 'type' => 'text']],
                            ],
                        ],
                    ],
                    ['text' => ' de peregrinação.', 'type' => 'text'],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q1'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '1', 'style' => 'v'], 'items' => [['text' => '1', 'type' => 'text']]],
                    ['text' => 'Na minha angústia clamei ao Senhor.', 'type' => 'text', 'attrs' => ['verseId' => 'PSA.120.1']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'PSA', '120', 'DEV');

        expect($verses)->toHaveCount(1);
        $v1 = $verses->firstOrFail();
        expect($v1->number)->toBe(1)
            ->and($v1->titles)->toHaveCount(1)
            ->and($v1->titles->firstOrFail()->text)->toBe('Cântico {{1}} de peregrinação.')
            ->and($v1->titles->firstOrFail()->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v1->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::START)
            ->and($v1->references)->toHaveCount(1)
            ->and($v1->references->firstOrFail()->slug)->toBe('1')
            ->and($v1->references->firstOrFail()->text)->toBe('Ou dos Degraus; também nos Sal 121.1 a Sal 134.1.')
            ->and($v1->text)->toContain('Na minha angústia clamei ao Senhor.');
    });

    it('includes direct text nodes inside note in reference text', function () {
        // api.bible can put plain text items (type "text") as direct children of note alongside char tags (e.g. MRK.5.34 NVI)
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'p'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '34', 'style' => 'v'], 'items' => [['text' => '34', 'type' => 'text']]],
                    ['text' => 'Então ele lhe disse: "Filha, a sua fé a curou!', 'type' => 'text', 'attrs' => ['verseId' => 'MRK.5.34']],
                    [
                        'name' => 'note',
                        'type' => 'tag',
                        'attrs' => ['caller' => '+', 'style' => 'f', 'id' => 'MRK.5.34!f.1', 'verseId' => 'MRK.5.34'],
                        'items' => [
                            [
                                'name' => 'char',
                                'type' => 'tag',
                                'attrs' => ['style' => 'fr'],
                                'items' => [['text' => '5.34 ', 'type' => 'text']],
                            ],
                            ['text' => ' Ou ', 'type' => 'text'],
                            [
                                'name' => 'char',
                                'type' => 'tag',
                                'attrs' => ['style' => 'fqa', 'closed' => 'false'],
                                'items' => [['text' => 'a salvou!', 'type' => 'text']],
                            ],
                        ],
                    ],
                    ['text' => ' Vá em paz."', 'type' => 'text', 'attrs' => ['verseId' => 'MRK.5.34']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'MRK', '5', 'NVI');

        expect($verses)->toHaveCount(1);
        $v = $verses->firstOrFail();
        expect($v->number)->toBe(34)
            ->and($v->references)->toHaveCount(1)
            ->and($v->references->firstOrFail()->text)->toBe('5.34  Ou a salvou!')
            ->and($v->text)->toContain('curou!{{1}} Vá em paz.');
    });

    it('extracts inline note and inserts slug in verse text', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q1'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '109', 'style' => 'v'], 'items' => []],
                    ['text' => 'A minha vida está sempre em perigo', 'type' => 'text', 'attrs' => ['verseId' => 'PSA.119.109']],
                    [
                        'name' => 'note',
                        'type' => 'tag',
                        'attrs' => ['style' => 'f', 'verseId' => 'PSA.119.109'],
                        'items' => [
                            [
                                'name' => 'char',
                                'type' => 'tag',
                                'attrs' => ['style' => 'ft'],
                                'items' => [['text' => 'Hebraico: em minhas mãos.', 'type' => 'text']],
                            ],
                        ],
                    ],
                    ['text' => ', mas não me esqueço da tua lei.', 'type' => 'text', 'attrs' => ['verseId' => 'PSA.119.109']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'PSA', '119', 'DEV');

        expect($verses)->toHaveCount(1);
        $v = $verses->firstOrFail();
        expect($v->number)->toBe(109)
            ->and($v->references->firstOrFail()->text)->toBe('Hebraico: em minhas mãos.')
            ->and($v->text)->toContain('perigo{{1}}, mas');
    });

    it('adds newline when blank paragraph (style b) is encountered', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'p'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '1', 'style' => 'v'], 'items' => [['text' => '1', 'type' => 'text']]],
                    ['text' => 'First verse line.', 'type' => 'text', 'attrs' => ['verseId' => 'TST.1.1']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'b'],
                'items' => [],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'p'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '2', 'style' => 'v'], 'items' => [['text' => '2', 'type' => 'text']]],
                    ['text' => 'Second verse after blank.', 'type' => 'text', 'attrs' => ['verseId' => 'TST.1.2']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'TST', '1', 'DEV');

        expect($verses)->toHaveCount(2);
        $v1 = $verses[0];
        $v2 = $verses[1];
        expect($v1->text)->toEndWith("\n\n")
            ->and($v1->text)->toContain('First verse line.')
            ->and($v2->text)->toContain('Second verse after blank.');
    });

    it('parses unified api.bible fixture with all structure variants', function () {
        $log = Log::spy();

        $path = dirname(__DIR__, 3).'/Fixtures/api_bible_chapter_content.json';
        $json = File::json($path);
        $content = $json['data']['content'];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'TST', '1', 'DEV');

        // Every structure variant in the fixture is handled, so nothing should be reported as skipped or unknown
        $log->shouldNotHaveReceived('warning');

        expect($verses)->toHaveCount(10);

        // Verse 1: book main title (mt) is skipped; section title (s1) with note placeholder, reference title (r), chapter-label note (ref_prefix), text, inline footnote; titles before first verse have position start
        $v1 = $verses[0];
        expect($v1->number)->toBe(1)
            ->and($v1->text)->not->toContain('Livro fixture')
            ->and($v1->titles)->toHaveCount(2)
            ->and($v1->titles[0]->text)->toBe('Titulo secao {{2}} fixture')
            ->and($v1->titles[0]->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v1->titles[0]->position)->toBe(VerseTitlePositionEnum::START)
            ->and($v1->titles[1]->text)->toBe('Titulo referencia fixture')
            ->and($v1->titles[1]->type)->toBe(VerseTitleTypeEnum::REFERENCE)
            ->and($v1->titles[1]->position)->toBe(VerseTitlePositionEnum::START)
            ->and($v1->text)->toStartWith('{{1}}')
            ->and($v1->text)->toContain('Texto verso um corpo principal')
            ->and($v1->text)->toContain('{{3}}')
            ->and($v1->references)->toHaveCount(3)
            ->and($v1->references[0]->slug)->toBe('1')
            ->and($v1->references[0]->text)->toContain('Nota sintética no cl')
            ->and($v1->references[1]->slug)->toBe('2')
            ->and($v1->references[1]->text)->toBe('Nota dentro do titulo de secao.')
            ->and($v1->references[2]->slug)->toBe('3')
            ->and($v1->references[2]->text)->toContain('Variante alternativa sintetica');

        // Verse 2: text + cross-reference note (style x); note with direct text node (char + text + char); qa "Interlúdio" + note after verse -> title on verse 2 with position end; blank para (b) after adds extra newline
        $v2 = $verses[1];
        expect($v2->number)->toBe(2)
            ->and($v2->titles)->toHaveCount(1)
            ->and($v2->titles[0]->text)->toBe('Interlúdio{{3}}')
            ->and($v2->titles[0]->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v2->titles[0]->position)->toBe(VerseTitlePositionEnum::END)
            ->and($v2->text)->toContain('Paragrafo dois lorem ipsum')
            ->and($v2->text)->toContain('{{1}}')
            ->and($v2->text)->toContain('{{2}}')
            ->and($v2->text)->toContain("\n\n")
            ->and($v2->references)->toHaveCount(3)
            ->and($v2->references[0]->text)->toBe('Ref cruzada ficticia Xyz 2.1-3')
            ->and($v2->references[1]->slug)->toBe('2')
            ->and($v2->references[1]->text)->toContain('1.2 ')
            ->and($v2->references[1]->text)->toContain('ou')
            ->and($v2->references[1]->text)->toContain('variante com texto direto na nota.')
            ->and($v2->references[2]->slug)->toBe('3')
            ->and($v2->references[2]->text)->toContain('Selá. Termo musical ou literário');

        // Verses 3, 4, 5: multiple verses in same paragraph; verse 5 has continuation via para with vid
        $v3 = $verses[2];
        expect($v3->number)->toBe(3)->and($v3->text)->toContain('Verso tres consectetur');
        $v4 = $verses[3];
        expect($v4->number)->toBe(4)->and($v4->text)->toContain('Verso quatro sed do');
        $v5 = $verses[4];
        expect($v5->number)->toBe(5)
            ->and($v5->text)->toContain('Verso cinco incididunt')
            ->and($v5->text)->toContain('Continuacao verso cinco et dolore');

        // Verse 6: paragraph break (q1 then q2) inserts newline; char (sc) inline text; qa "Interlúdio" (no note) flushed when verse 7 tag is found -> title with position end
        $v6 = $verses[5];
        expect($v6->number)->toBe(6)
            ->and($v6->titles)->toHaveCount(1)
            ->and($v6->titles[0]->text)->toBe('Interlúdio')
            ->and($v6->titles[0]->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v6->titles[0]->position)->toBe(VerseTitlePositionEnum::END)
            ->and($v6->text)->toContain('Verso seis primeira linha')
            ->and($v6->text)->toContain("\n")
            ->and($v6->text)->toContain('Segunda linha')
            ->and($v6->text)->toContain('Destaque')
            ->and($v6->text)->toContain('fim do verso seis');

        // Verse 7: s1 title with note + sp (speaker) title with note -> both titles and references stay on verse 7 (position end)
        $v7 = $verses[6];
        expect($v7->number)->toBe(7)
            ->and($v7->titles)->toHaveCount(2)
            ->and($v7->titles[0]->text)->toBe('Titulo entre versos{{1}}')
            ->and($v7->titles[0]->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v7->titles[0]->position)->toBe(VerseTitlePositionEnum::END)
            ->and($v7->titles[1]->text)->toBe('A Amada{{2}}')
            ->and($v7->titles[1]->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v7->titles[1]->position)->toBe(VerseTitlePositionEnum::END)
            ->and($v7->references)->toHaveCount(2)
            ->and($v7->references[0]->slug)->toBe('1')
            ->and($v7->references[0]->text)->toBe('1.8 Nota do titulo com verseId apontando para o proximo verso.')
            ->and($v7->references[1]->slug)->toBe('2')
            ->and($v7->references[1]->text)->toContain('Os subtítulos identificam os interlocutores')
            ->and($v7->references[1]->text)->toContain('não fazem parte do texto original')
            ->and($v7->text)->toContain('Verso sete texto antes do titulo.');

        // Verse 8: must have no titles and no references (they belong to verse 7)
        $v8 = $verses[7];
        expect($v8->number)->toBe(8)
            ->and($v8->titles)->toHaveCount(0)
            ->and($v8->references)->toHaveCount(0)
            ->and($v8->text)->toContain('Verso oito texto apos o titulo.');

        // Verse 9: text with verseId in p, then qm1 with char (tl) + text without verseId, then qm2 texts without verseId (DAN.5 pattern)
        $v9 = $verses[8];
        expect($v9->number)->toBe(9)
            ->and($v9->text)->toContain('Significado das palavras:')
            ->and($v9->text)->toContain('Mene')
            ->and($v9->text)->toContain(': Deus contou os dias')
            ->and($v9->text)->toContain('do teu reinado')
            ->and($v9->text)->toContain('e determinou o seu fim.');

        // Verse 10: text with verseId in p, then blank para (b), then pi1 with text without verseId (2CH.36 pattern)
        $v10 = $verses[9];
        expect($v10->number)->toBe(10)
            ->and($v10->text)->toContain('Assim declaro eu, rei:')
            ->and($v10->text)->toContain('O Senhor deu-me todos os reinos da terra');
    });

    it('assigns position start to titles that appear before the first verse', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'd'],
                'items' => [['text' => 'Título antes do verso um', 'type' => 'text']],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'p'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '1', 'style' => 'v'], 'items' => [['text' => '1', 'type' => 'text']]],
                    ['text' => 'Texto do verso um.', 'type' => 'text', 'attrs' => ['verseId' => 'TST.1.1']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'TST', '1', 'DEV');

        expect($verses)->toHaveCount(1);
        $v1 = $verses->firstOrFail();
        expect($v1->titles)->toHaveCount(1)
            ->and($v1->titles->firstOrFail()->text)->toBe('Título antes do verso um')
            ->and($v1->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::START);
    });

    it('assigns position end to section title (qa) that appears after a verse and attaches it to previous verse', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'p'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '1', 'style' => 'v'], 'items' => [['text' => '1', 'type' => 'text']]],
                    ['text' => 'Verso um.', 'type' => 'text', 'attrs' => ['verseId' => 'TST.1.1']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'qa'],
                'items' => [
                    ['text' => 'Interlúdio', 'type' => 'text', 'attrs' => ['verseId' => 'TST.1.1', 'verseOrgIds' => ['TST.1.2']]],
                    [
                        'name' => 'note',
                        'type' => 'tag',
                        'attrs' => ['style' => 'f', 'verseId' => 'TST.1.1'],
                        'items' => [
                            [
                                'name' => 'char',
                                'type' => 'tag',
                                'attrs' => ['style' => 'ft'],
                                'items' => [['text' => 'Nota do interlúdio.', 'type' => 'text']],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'p'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '2', 'style' => 'v'], 'items' => [['text' => '2', 'type' => 'text']]],
                    ['text' => 'Verso dois.', 'type' => 'text', 'attrs' => ['verseId' => 'TST.1.2']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'TST', '1', 'DEV');

        expect($verses)->toHaveCount(2);
        $v1 = $verses[0];
        expect($v1->titles)->toHaveCount(1)
            ->and($v1->titles->firstOrFail()->text)->toBe('Interlúdio{{1}}')
            ->and($v1->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::END)
            ->and($v1->references)->toHaveCount(1)
            ->and($v1->references->firstOrFail()->text)->toBe('Nota do interlúdio.');
        $v2 = $verses[1];
        expect($v2->titles)->toHaveCount(0)
            ->and($v2->text)->toContain('Verso dois.');
    });

    it('attaches section title note reference to previous verse when note verseId points to next verse', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q1'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '1', 'style' => 'v'], 'items' => [['text' => '1', 'type' => 'text']]],
                    ['text' => 'Cântico dos Cânticos de Salomão.', 'type' => 'text', 'attrs' => ['verseId' => 'SNG.1.1']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 's1'],
                'items' => [
                    ['text' => 'A Amada', 'type' => 'text'],
                    [
                        'name' => 'note',
                        'type' => 'tag',
                        'attrs' => ['caller' => '+', 'style' => 'f', 'id' => 'SNG.1.2!f.1', 'verseId' => 'SNG.1.2'],
                        'items' => [
                            [
                                'name' => 'char',
                                'type' => 'tag',
                                'attrs' => ['style' => 'fr', 'closed' => 'false'],
                                'items' => [['text' => '1.2 ', 'type' => 'text']],
                            ],
                            [
                                'name' => 'char',
                                'type' => 'tag',
                                'attrs' => ['style' => 'ft', 'closed' => 'false'],
                                'items' => [['text' => 'Nota explicativa sobre os interlocutores.', 'type' => 'text']],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q1'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '2', 'style' => 'v'], 'items' => [['text' => '2', 'type' => 'text']]],
                    ['text' => 'Ah, se ele me beijasse.', 'type' => 'text', 'attrs' => ['verseId' => 'SNG.1.2']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'SNG', '1', 'DEV');

        expect($verses)->toHaveCount(2);

        $v1 = $verses[0];
        expect($v1->number)->toBe(1)
            ->and($v1->titles)->toHaveCount(1)
            ->and($v1->titles->firstOrFail()->text)->toBe('A Amada{{1}}')
            ->and($v1->titles->firstOrFail()->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v1->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::END)
            ->and($v1->references)->toHaveCount(1)
            ->and($v1->references->firstOrFail()->slug)->toBe('1')
            ->and($v1->references->firstOrFail()->text)->toContain('Nota explicativa sobre os interlocutores.')
            ->and($v1->text)->toContain('Cântico dos Cânticos de Salomão.');

        $v2 = $verses[1];
        expect($v2->number)->toBe(2)
            ->and($v2->titles)->toHaveCount(0)
            ->and($v2->references)->toHaveCount(0)
            ->and($v2->text)->toContain('Ah, se ele me beijasse.');
    });

    it('attaches remaining titles at end of chapter to last verse with position end', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'p'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '1', 'style' => 'v'], 'items' => [['text' => '1', 'type' => 'text']]],
                    ['text' => 'Único verso.', 'type' => 'text', 'attrs' => ['verseId' => 'TST.1.1']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'qa'],
                'items' => [
                    ['text' => 'Interlúdio', 'type' => 'text', 'attrs' => ['verseId' => 'TST.1.1', 'verseOrgIds' => ['TST.1.2']]],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'TST', '1', 'DEV');

        expect($verses)->toHaveCount(1);
        $v1 = $verses->firstOrFail();
        expect($v1->titles)->toHaveCount(1)
            ->and($v1->titles->firstOrFail()->text)->toBe('Interlúdio')
            ->and($v1->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::END);
    });

    it('assigns position custom with slug to speaker title (sp) that appears mid-verse', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '4', 'style' => 'v'], 'items' => [['text' => '4', 'type' => 'text']]],
                    ['text' => 'Leve-me com você! Vamos correr juntos!', 'type' => 'text', 'attrs' => ['verseId' => 'SNG.1.4']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'sp', 'vid' => 'SNG 1:4'],
                'items' => [
                    ['text' => 'As mulheres de Jerusalém', 'type' => 'text'],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q', 'vid' => 'SNG 1:4'],
                'items' => [
                    ['text' => 'Ó rei, estamos alegres e felizes por sua causa!', 'type' => 'text', 'attrs' => ['verseId' => 'SNG.1.4']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'sp', 'vid' => 'SNG 1:4'],
                'items' => [
                    ['text' => 'A Amada', 'type' => 'text'],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q', 'vid' => 'SNG 1:4'],
                'items' => [
                    ['text' => 'Com razão elas o amam.', 'type' => 'text', 'attrs' => ['verseId' => 'SNG.1.4']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'SNG', '1', 'DEV');

        expect($verses)->toHaveCount(1);
        $v4 = $verses->firstOrFail();
        expect($v4->number)->toBe(4)
            ->and($v4->titles)->toHaveCount(2)
            ->and($v4->titles[0]->text)->toBe('As mulheres de Jerusalém')
            ->and($v4->titles[0]->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v4->titles[0]->position)->toBe(VerseTitlePositionEnum::CUSTOM)
            ->and($v4->titles[0]->slug)->toBe('1')
            ->and($v4->titles[1]->text)->toBe('A Amada')
            ->and($v4->titles[1]->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v4->titles[1]->position)->toBe(VerseTitlePositionEnum::CUSTOM)
            ->and($v4->titles[1]->slug)->toBe('2')
            ->and($v4->text)->toContain('[[1]]')
            ->and($v4->text)->toContain('[[2]]')
            ->and($v4->text)->toContain('Leve-me com você!')
            ->and($v4->text)->toContain('Ó rei, estamos alegres')
            ->and($v4->text)->toContain('Com razão elas o amam.');
    });

    it('buffers speaker title (sp) as regular section title when no verse is active yet', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'sp'],
                'items' => [
                    ['text' => 'A Amada', 'type' => 'text'],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '2', 'style' => 'v'], 'items' => [['text' => '2', 'type' => 'text']]],
                    ['text' => 'Ah, se ele me beijasse com beijos de sua boca!', 'type' => 'text', 'attrs' => ['verseId' => 'SNG.1.2']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'SNG', '1', 'DEV');

        expect($verses)->toHaveCount(1);
        $v2 = $verses->firstOrFail();
        expect($v2->number)->toBe(2)
            ->and($v2->titles)->toHaveCount(1)
            ->and($v2->titles->firstOrFail()->text)->toBe('A Amada')
            ->and($v2->titles->firstOrFail()->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v2->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::START)
            ->and($v2->titles->firstOrFail()->slug)->toBeNull()
            ->and($v2->text)->toContain('Ah, se ele me beijasse');
    });

    it('assigns position end to speaker title (sp) between two different verses', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '7', 'style' => 'v'], 'items' => [['text' => '7', 'type' => 'text']]],
                    ['text' => 'Texto do verso sete.', 'type' => 'text', 'attrs' => ['verseId' => 'SNG.1.7']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'sp'],
                'items' => [
                    ['text' => 'O Amado', 'type' => 'text'],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '8', 'style' => 'v'], 'items' => [['text' => '8', 'type' => 'text']]],
                    ['text' => 'Texto do verso oito.', 'type' => 'text', 'attrs' => ['verseId' => 'SNG.1.8']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'SNG', '1', 'DEV');

        expect($verses)->toHaveCount(2);
        $v7 = $verses[0];
        expect($v7->number)->toBe(7)
            ->and($v7->titles)->toHaveCount(1)
            ->and($v7->titles->firstOrFail()->text)->toBe('O Amado')
            ->and($v7->titles->firstOrFail()->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v7->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::END)
            ->and($v7->titles->firstOrFail()->slug)->toBeNull();

        $v8 = $verses[1];
        expect($v8->number)->toBe(8)
            ->and($v8->titles)->toHaveCount(0);
    });

    it('processes note inside speaker title (sp) and adds reference to verse that receives the title', function () {
        // Mirrors api.bible NVT SNG.1: "A Amada" subtitle with footnote about interlocutors
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'p'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '1', 'style' => 'v'], 'items' => [['text' => '1', 'type' => 'text']]],
                    ['text' => 'Este é o cântico dos cânticos de Salomão.', 'type' => 'text', 'attrs' => ['verseId' => 'SNG.1.1']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'sp'],
                'items' => [
                    ['text' => 'A Amada', 'type' => 'text'],
                    [
                        'name' => 'note',
                        'type' => 'tag',
                        'attrs' => ['caller' => '-', 'style' => 'f', 'id' => 'SNG.1.2!f.1', 'verseId' => 'SNG.1.2'],
                        'items' => [
                            [
                                'name' => 'char',
                                'type' => 'tag',
                                'attrs' => ['style' => 'fr', 'closed' => 'false'],
                                'items' => [['text' => '1.1 ', 'type' => 'text']],
                            ],
                            [
                                'name' => 'char',
                                'type' => 'tag',
                                'attrs' => ['style' => 'ft', 'closed' => 'false'],
                                'items' => [
                                    [
                                        'text' => 'Os subtítulos identificam os interlocutores e não fazem parte do texto original, embora o hebraico geralmente forneça indicações por meio do gênero de quem fala.',
                                        'type' => 'text',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'q'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '2', 'style' => 'v'], 'items' => [['text' => '2', 'type' => 'text']]],
                    ['text' => 'Beije-me, beije-me mais uma vez,', 'type' => 'text', 'attrs' => ['verseId' => 'SNG.1.2']],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'SNG', '1', 'DEV');

        expect($verses)->toHaveCount(2);

        $v1 = $verses[0];
        expect($v1->number)->toBe(1)
            ->and($v1->titles)->toHaveCount(1)
            ->and($v1->titles->firstOrFail()->text)->toBe('A Amada{{1}}')
            ->and($v1->titles->firstOrFail()->type)->toBe(VerseTitleTypeEnum::SECTION)
            ->and($v1->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::END)
            ->and($v1->references)->toHaveCount(1)
            ->and($v1->references->firstOrFail()->slug)->toBe('1')
            ->and($v1->references->firstOrFail()->text)->toContain('Os subtítulos identificam os interlocutores')
            ->and($v1->references->firstOrFail()->text)->toContain('não fazem parte do texto original')
            ->and($v1->text)->toContain('Este é o cântico dos cânticos de Salomão.');

        $v2 = $verses[1];
        expect($v2->number)->toBe(2)
            ->and($v2->titles)->toHaveCount(0)
            ->and($v2->references)->toHaveCount(0)
            ->and($v2->text)->toContain('Beije-me, beije-me mais uma vez,');
    });

    it('uses currentVerseNumber for qm1/qm2 poetry text without verseId (DAN.5 pattern)', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'p'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '26', 'style' => 'v'], 'items' => [['text' => '26', 'type' => 'text']]],
                    ['text' => '"E este é o significado dessas palavras:', 'type' => 'text', 'attrs' => ['verseId' => 'DAN.5.26']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'qm1'],
                'items' => [
                    [
                        'name' => 'char',
                        'type' => 'tag',
                        'attrs' => ['style' => 'tl'],
                        'items' => [['text' => 'Mene', 'type' => 'text']],
                    ],
                    ['text' => ': Deus contou os dias', 'type' => 'text'],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'qm2'],
                'items' => [
                    ['text' => 'do teu reinado', 'type' => 'text'],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'qm2'],
                'items' => [
                    ['text' => 'e determinou o seu fim.', 'type' => 'text'],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'qm1'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '27', 'style' => 'v'], 'items' => [['text' => '27', 'type' => 'text']]],
                    [
                        'name' => 'char',
                        'type' => 'tag',
                        'attrs' => ['style' => 'tl'],
                        'items' => [['text' => 'Tequel', 'type' => 'text']],
                    ],
                    ['text' => ': Foste pesado na balança', 'type' => 'text'],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'qm2'],
                'items' => [
                    ['text' => 'e achado em falta.', 'type' => 'text'],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'qm1'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '28', 'style' => 'v'], 'items' => [['text' => '28', 'type' => 'text']]],
                    [
                        'name' => 'char',
                        'type' => 'tag',
                        'attrs' => ['style' => 'tl'],
                        'items' => [['text' => 'Peres', 'type' => 'text']],
                    ],
                    ['text' => ': Teu reino foi dividido', 'type' => 'text'],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'qm2'],
                'items' => [
                    ['text' => 'e entregue aos medos e persas".', 'type' => 'text'],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, 'DAN', '5', 'NVI');

        expect($verses)->toHaveCount(3);

        $v26 = $verses[0];
        expect($v26->number)->toBe(26)
            ->and($v26->text)->toContain('"E este é o significado dessas palavras:')
            ->and($v26->text)->toContain('Mene')
            ->and($v26->text)->toContain(': Deus contou os dias')
            ->and($v26->text)->toContain('do teu reinado')
            ->and($v26->text)->toContain('e determinou o seu fim.');

        $v27 = $verses[1];
        expect($v27->number)->toBe(27)
            ->and($v27->text)->toContain('Tequel')
            ->and($v27->text)->toContain(': Foste pesado na balança')
            ->and($v27->text)->toContain('e achado em falta.');

        $v28 = $verses[2];
        expect($v28->number)->toBe(28)
            ->and($v28->text)->toContain('Peres')
            ->and($v28->text)->toContain(': Teu reino foi dividido')
            ->and($v28->text)->toContain('e entregue aos medos e persas".');
    });

    it('uses currentVerseNumber for pi1 indented text without verseId (2CH.36 pattern)', function () {
        $content = [
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'p'],
                'items' => [
                    ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '23', 'style' => 'v'], 'items' => [['text' => '23', 'type' => 'text']]],
                    ['text' => '"Assim declaro eu, Ciro, rei da Pérsia:', 'type' => 'text', 'attrs' => ['verseId' => '2CH.36.23']],
                ],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'b'],
                'items' => [],
            ],
            [
                'name' => 'para',
                'type' => 'tag',
                'attrs' => ['style' => 'pi1'],
                'items' => [
                    [
                        'text' => '"O Senhor, o Deus dos céus, deu-me todos os reinos da terra e designou-me para construir um templo para ele em Jerusalém, na terra de Judá. Quem dentre vocês pertencer ao seu povo vá para Jerusalém, e que o Senhor, o seu Deus, esteja com ele".',
                        'type' => 'text',
                    ],
                ],
            ],
        ];

        $parser = app(ApiBibleContentParser::class);
        $verses = $parser->parse($content, '2CH', '36', 'NVI');

        expect($verses)->toHaveCount(1);

        $v23 = $verses->firstOrFail();
        expect($v23->number)->toBe(23)
            ->and($v23->text)->toContain('"Assim declaro eu, Ciro, rei da Pérsia:')
            ->and($v23->text)->toContain('"O Senhor, o Deus dos céus, deu-me todos os reinos da terra');
    });

    describe('acrostic letters (qac)', function () {
        $text = fn (string $text, string $verseId) => ['text' => $text, 'type' => 'text', 'attrs' => ['verseId' => $verseId]];
        $verse = fn (string $number) => ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => $number, 'style' => 'v'], 'items' => [['text' => $number, 'type' => 'text']]];
        $letter = fn (string $letter, string $verseId) => ['name' => 'char', 'type' => 'tag', 'attrs' => ['style' => 'qac'], 'items' => [$text($letter, $verseId)]];
        $para = fn (string $style, array $items) => ['name' => 'para', 'type' => 'tag', 'attrs' => ['style' => $style], 'items' => $items];

        it('moves the letter to the prefix of the verse it opens', function () use ($text, $verse, $letter, $para) {
            // The letter and the space after it carry the ID of the previous verse, except in the first one.
            $verses = app(ApiBibleContentParser::class)->parse([
                $para('s1', [['text' => 'Jerusalém destruída', 'type' => 'text']]),
                $para('q', [$letter('Álefe —', 'LAM.1.1'), $text(' ', 'LAM.1.1'), $verse('1'), $text('Como jaz solitária', 'LAM.1.1')]),
                $para('q', [$text('a cidade outrora populosa!', 'LAM.1.1')]),
                $para('q', [$letter('Bete —', 'LAM.1.1'), $text(' ', 'LAM.1.1'), $verse('2'), $text('Chora amargamente', 'LAM.1.2')]),
                $para('q', [$verse('3'), $text('Judá foi levado ao exílio', 'LAM.1.3')]),
            ], 'LAM', '1', 'DEV');

            expect($verses->pluck('prefix')->all())->toBe(['Álefe —', 'Bete —', null])
                ->and($verses[0]->text)->toBe("Como jaz solitária\na cidade outrora populosa!\n")
                ->and($verses[1]->text)->toBe("Chora amargamente\n")
                ->and($verses[0]->titles)->toHaveCount(1)
                ->and($verses[0]->titles->firstOrFail()->text)->toBe('Jerusalém destruída')
                ->and($verses[0]->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::START);
        });

        it('keeps the letter in the text when it is inside the verse', function (array $items) use ($para) {
            $verses = app(ApiBibleContentParser::class)->parse([$para('q', $items)], 'PSA', '25', 'DEV');

            expect($verses->firstOrFail()->prefix)->toBeNull()
                ->and($verses->firstOrFail()->text)->toBe("A ti, Senhor\n");
        })->with([
            'followed by text' => [[$verse('1'), $letter('A', 'PSA.25.1'), $text(' ti, Senhor', 'PSA.25.1')]],
            'at the end of the paragraph' => [[$verse('1'), $text('A ti, ', 'PSA.25.1'), $letter('Senhor', 'PSA.25.1')]],
        ]);
    });

    describe('text that could be lost', function () {
        $text = fn (string $text) => ['text' => $text, 'type' => 'text', 'attrs' => ['verseId' => 'GEN.1.1']];
        $tag = fn (string $name, string $style, array $items) => ['name' => $name, 'type' => 'tag', 'attrs' => ['style' => $style, 'verseId' => 'GEN.1.1'], 'items' => $items];
        $verse = ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '1', 'style' => 'v'], 'items' => []];
        $base = $tag('para', 'p', [$verse, $text('Base')]);

        it('warns when it cannot read the text', function (array $content, string $message) {
            $log = Log::spy();

            app(ApiBibleContentParser::class)->parse($content, 'GEN', '1', 'DEV');

            $log->shouldHaveReceived('warning')
                ->withArgs(fn (string $logged, array $context) => str_contains($logged, $message)
                    && $context['context'] === 'GEN.1'
                    && $context['version_abbreviation'] === 'DEV')
                ->once();
        })->with([
            'note inside a char' => [
                [$tag('para', 'p', [$verse, $tag('char', 'wj', [$text('Dito'), $tag('note', 'f', [$text('Nota')])])])],
                'unhandled nested item skipped',
            ],
            'unknown tag inside a title' => [
                [$tag('para', 's1', [$text('Título'), $tag('figure', '', [$text('Legenda')])]), $base],
                'unhandled nested item skipped',
            ],
            'unknown paragraph style' => [
                [$base, $tag('para', 'ie', [$text('Texto')])],
                'unknown paragraph style',
            ],
            'unknown structure at the top level' => [
                [$base, $tag('sidebar', '', [$tag('para', 'p', [$text('Texto')])])],
                'non-para content skipped',
            ],
            'unknown item in a table row' => [
                [$base, $tag('table', '', [$tag('row', 'tr', [$tag('figure', '', [$text('Legenda')])])])],
                'unhandled item type',
            ],
            'text in a table outside a row' => [
                [$base, $tag('table', '', [$text('Lista dos chefes')])],
                'non-row table content skipped',
            ],
            'unknown tag in a table outside a row' => [
                [$base, $tag('table', '', [$tag('para', 'p', [$text('Lista dos chefes')])])],
                'non-row table content skipped',
            ],
            'title in a chapter without verses' => [
                [$tag('para', 's1', [$text('Título')])],
                'title skipped',
            ],
        ]);

        it('does not warn about an empty paragraph of an unknown style', function () use ($tag, $base) {
            $log = Log::spy();

            $verses = app(ApiBibleContentParser::class)->parse([$tag('para', 'ie', []), $base], 'GEN', '1', 'DEV');

            expect($verses->firstOrFail()->text)->toBe("Base\n");
            $log->shouldNotHaveReceived('warning');
        });

        it('keeps the text of a blank paragraph (b) that is not blank', function () use ($text, $tag, $base) {
            $verses = app(ApiBibleContentParser::class)->parse([$base, $tag('para', 'b', [$text('Texto')])], 'GEN', '1', 'DEV');

            expect($verses->firstOrFail()->text)->toBe("Base\nTexto\n");
        });

        it('attaches the last title to the last verse with text', function () use ($text, $tag, $base) {
            $emptyVerse = $tag('para', 'q', [
                $tag('char', 'qac', [$text('Bete —')]),
                ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => '2', 'style' => 'v'], 'items' => []],
            ]);

            $verses = app(ApiBibleContentParser::class)->parse([$base, $emptyVerse, $tag('para', 's1', [$text('Título')])], 'GEN', '1', 'DEV');

            expect($verses->firstOrFail()->titles->pluck('text')->all())->toBe(['Título']);
        });

        it('reads section range titles (sr) as reference titles', function () use ($text, $tag, $base) {
            $verses = app(ApiBibleContentParser::class)->parse([$tag('para', 'sr', [$text('Mt 5—7')]), $base], 'GEN', '1', 'DEV');

            expect($verses->firstOrFail()->text)->toBe("Base\n")
                ->and($verses->firstOrFail()->titles->firstOrFail()->text)->toBe('Mt 5—7')
                ->and($verses->firstOrFail()->titles->firstOrFail()->type)->toBe(VerseTitleTypeEnum::REFERENCE);
        });

        it('keeps note keywords and ignores the note origin without warning', function () use ($text, $tag, $verse) {
            $log = Log::spy();
            $note = $tag('note', 'x', [
                $tag('char', 'xo', [$text('8.20 ')]),
                $tag('char', 'xk', [$text('muitas vezes: ')]),
                $tag('char', 'xt', [$text('Mt 9.6')]),
            ]);

            $verses = app(ApiBibleContentParser::class)->parse([$tag('para', 'p', [$verse, $text('Base'), $note])], 'GEN', '1', 'DEV');

            expect($verses->firstOrFail()->references->firstOrFail()->text)->toBe('muitas vezes: Mt 9.6');
            $log->shouldNotHaveReceived('warning');
        });

        it('keeps scripture quotations (xq) of cross references without warning', function () use ($text, $tag, $verse) {
            $log = Log::spy();
            $note = $tag('note', 'x', [
                $tag('char', 'xo', [$text('4.20 ')]),
                $tag('char', 'xt', [$text('Gn 33.20 ')]),
                $tag('char', 'xq', [$text('(?) ')]),
                $tag('char', 'xt', [$text('cp. Jo 4.12')]),
            ]);

            $verses = app(ApiBibleContentParser::class)->parse([$tag('para', 'p', [$verse, $text('Base'), $note])], 'GEN', '1', 'DEV');

            expect($verses->firstOrFail()->references->firstOrFail()->text)->toBe('Gn 33.20 (?) cp. Jo 4.12');
            $log->shouldNotHaveReceived('warning');
        });
    });

    describe('grouped verses and tables', function () {
        $block = 'NUM.1.5-NUM.1.16';
        $text = fn (string $text, string $verseId) => ['text' => $text, 'type' => 'text', 'attrs' => ['verseId' => $verseId]];
        $verse = fn (string $number) => ['name' => 'verse', 'type' => 'tag', 'attrs' => ['number' => $number, 'style' => 'v'], 'items' => [['text' => $number, 'type' => 'text']]];
        $tag = fn (string $name, string $style, array $items) => ['name' => $name, 'type' => 'tag', 'attrs' => ['style' => $style], 'items' => $items];
        $row = fn (string $cellStyle, array ...$cells) => $tag('row', 'tr', array_map(fn (array $items) => $tag('cell', $cellStyle, $items), $cells));

        it('returns grouped verses as a single item with its last number', function () use ($block, $text, $verse, $tag) {
            $log = Log::spy();
            $verses = app(ApiBibleContentParser::class)->parse([
                $tag('para', 'p', [$verse('4'), $text('Vocês chamarão um chefe.', 'NUM.1.4')]),
                $tag('para', 'p', [
                    $verse('5-16'),
                    $text('São estes os nomes que o ', $block),
                    $tag('char', 'nd', [$text('Senhor', $block)]),
                    $text(' escolheu:', $block),
                ]),
                $tag('para', 'p', [$verse('17-18'), $text('Então reuniram o povo.', 'NUM.1.17-NUM.1.18'), $verse('19'), $text('Assim foi feito.', 'NUM.1.19')]),
            ], 'NUM', '1', 'DEV');

            expect($verses->map(fn ($verse) => [$verse->number, $verse->numberEnd, $verse->text])->all())->toBe([
                [4, null, "Vocês chamarão um chefe.\n"],
                [5, 16, "São estes os nomes que o Senhor escolheu:\n"],
                [17, 18, 'Então reuniram o povo.'],
                [19, null, "Assim foi feito.\n"],
            ]);
            $log->shouldNotHaveReceived('warning');
        });

        it('reads a table as one line per row, keeping its notes', function () use ($block, $text, $verse, $tag, $row) {
            $log = Log::spy();
            $note = ['name' => 'note', 'type' => 'tag', 'attrs' => ['style' => 'f', 'verseId' => $block], 'items' => [
                $tag('char', 'ft', [['text' => 'Ou Eliasur.', 'type' => 'text']]),
            ]];

            $verses = app(ApiBibleContentParser::class)->parse([
                $tag('para', 'p', [$verse('5-16'), $text('São estes os nomes:', $block)]),
                $tag('para', 'b', []),
                $tag('table', '', [
                    $row('th1', [$text('Tribo ', $block)], [$text('Chefe', $block)]),
                    $row('tc1', [$text('Rúben ', $block)], [$text('Elisur', $block), $note]),
                    $row('tc1', [], [$text('Selumiel', $block)]),
                ]),
                $tag('para', 'p', [$verse('17'), $text('Então reuniram o povo.', 'NUM.1.17')]),
            ], 'NUM', '1', 'DEV');

            expect($verses[0]->text)->toBe("São estes os nomes:\n\n[[1]]Rúben: Elisur{{1}}\nSelumiel\n")
                ->and($verses[0]->titles)->toHaveCount(1)
                ->and($verses[0]->titles->firstOrFail()->text)->toBe('Tribo: Chefe')
                ->and($verses[0]->titles->firstOrFail()->type)->toBe(VerseTitleTypeEnum::TABLE_HEADER)
                ->and($verses[0]->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::CUSTOM)
                ->and($verses[0]->titles->firstOrFail()->slug)->toBe('1')
                ->and($verses[0]->references->pluck('text')->all())->toBe(['Ou Eliasur.'])
                ->and($verses[1]->text)->toBe("Então reuniram o povo.\n");
            $log->shouldNotHaveReceived('warning');
        });

        it('keeps the notes of a table header in the title', function () use ($block, $text, $verse, $tag, $row) {
            $note = ['name' => 'note', 'type' => 'tag', 'attrs' => ['style' => 'f', 'verseId' => $block], 'items' => [
                $tag('char', 'ft', [['text' => 'Ou líder.', 'type' => 'text']]),
            ]];

            $verses = app(ApiBibleContentParser::class)->parse([
                $tag('para', 'p', [$verse('5-16'), $text('Nomes:', $block)]),
                $tag('table', '', [$row('th1', [$text('Tribo ', $block)], [$text('Chefe', $block), $note]), $row('tc1', [$text('Rúben', $block)])]),
            ], 'NUM', '1', 'DEV');

            expect($verses->firstOrFail()->text)->toBe("Nomes:\n[[1]]Rúben\n")
                ->and($verses->firstOrFail()->titles->firstOrFail()->text)->toBe('Tribo: Chefe{{1}}')
                ->and($verses->firstOrFail()->references->pluck('text')->all())->toBe(['Ou líder.']);
        });

        it('places a section title above the table header that follows it', function () use ($block, $text, $verse, $tag, $row) {
            $verses = app(ApiBibleContentParser::class)->parse([
                $tag('para', 'p', [$verse('5-16'), $text('Nomes:', $block)]),
                $tag('para', 's1', [$text('Os chefes', $block)]),
                $tag('table', '', [$row('th1', [$text('Tribo', $block)]), $row('tc1', [$text('Rúben', $block)])]),
            ], 'NUM', '1', 'DEV');

            expect($verses->firstOrFail()->text)->toBe("Nomes:\n\n[[1]]\n[[2]]Rúben\n")
                ->and($verses->firstOrFail()->titles->pluck('text')->all())->toBe(['Os chefes', 'Tribo']);
        });

        it('shows a table header that comes before the first verse as its title', function () use ($text, $verse, $tag, $row) {
            $verses = app(ApiBibleContentParser::class)->parse([
                $tag('table', '', [$row('th1', [$text('Tribo', 'NUM.1.1')]), $row('tc1', [$verse('1'), $text('Rúben', 'NUM.1.1')])]),
            ], 'NUM', '1', 'DEV');

            expect($verses->firstOrFail()->text)->toBe("Rúben\n")
                ->and($verses->firstOrFail()->titles->firstOrFail()->text)->toBe('Tribo')
                ->and($verses->firstOrFail()->titles->firstOrFail()->position)->toBe(VerseTitlePositionEnum::START);
        });

        it('reads a header row that opens a verse as text', function () use ($text, $verse, $tag, $row) {
            $verses = app(ApiBibleContentParser::class)->parse([
                $tag('para', 'p', [$verse('4'), $text('Base', 'NUM.1.4')]),
                $tag('table', '', [$row('th1', [$verse('5'), $text('Tribo ', 'NUM.1.5')], [$text('Chefe', 'NUM.1.5')])]),
            ], 'NUM', '1', 'DEV');

            expect($verses->pluck('number')->all())->toBe([4, 5])
                ->and($verses[1]->text)->toBe("Tribo: Chefe\n")
                ->and($verses[1]->titles)->toBeEmpty();
        });
    });
});
