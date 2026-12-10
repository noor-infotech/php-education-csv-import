<?php

declare(strict_types=1);

namespace NoorInfotech\CsvImport;

/**
 * One validation problem in one cell of one row.
 *
 * Line numbers are 1-based and count the header row: the header is
 * line 1, so the first data row is line 2.
 */
final class RowError
{
    public function __construct(
        public readonly int $line,
        public readonly string $column,
        public readonly ?string $value,
        public readonly string $message,
    ) {
    }

    /**
     * @return array{line: int, column: string, value: string|null, message: string}
     */
    public function toArray(): array
    {
        return [
            'line' => $this->line,
            'column' => $this->column,
            'value' => $this->value,
            'message' => $this->message,
        ];
    }
}
