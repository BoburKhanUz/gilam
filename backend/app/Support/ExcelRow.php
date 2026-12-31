<?php

declare(strict_types=1);

namespace App\Support;

/** One emphasised row of an ExcelExport (a section title or a total). */
final readonly class ExcelRow
{
    /** @param list<scalar|\DateTimeInterface|null> $values */
    public function __construct(public array $values) {}
}
