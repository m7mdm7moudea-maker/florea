<?php

namespace App\Reports\Kit;

/** A titled table. The rows are keyed by column key; in Excel every section is its own sheet. */
final class Section
{
    /**
     * @param  list<Column>  $columns
     * @param  iterable<array<string, mixed>>  $rows  re-iterable (array, Collection or a fresh-generator object)
     */
    public function __construct(
        public readonly string $title,
        public readonly array $columns,
        public readonly iterable $rows,
        public readonly ?string $note = null,
    ) {}
}
