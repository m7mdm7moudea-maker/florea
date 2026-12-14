<?php

namespace App\Reports\Kit;

/** A titled table. The rows are keyed by column key; in Excel every section is its own sheet. */
final class Section
{
    /**
     * @param  list<Column>  $columns
     * @param  iterable<array<string, mixed>>  $rows  re-iterable (array, Collection or a fresh-generator object)
     * @param  int|null  $count  how many rows there are, when the database already knows
     * @param  array<string, int|float>|null  $totals  column key => total, for the PDF columns marked `total`. With both given the
     *                                                 PDF reads only the rows it prints, so a list of thousands stays quick.
     */
    public function __construct(
        public readonly string $title,
        public readonly array $columns,
        public readonly iterable $rows,
        public readonly ?string $note = null,
        public readonly ?int $count = null,
        public readonly ?array $totals = null,
    ) {}
}
