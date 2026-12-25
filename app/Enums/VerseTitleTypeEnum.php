<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Type of title within a verse (section headers, cross-references or table headers).
 */
enum VerseTitleTypeEnum: string
{
    case SECTION = 'section';
    case REFERENCE = 'reference';
    case TABLE_HEADER = 'table_header';
}
