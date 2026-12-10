<?php

declare(strict_types=1);

namespace NoorInfotech\CsvImport;

/**
 * The result of validating one CSV file.
 *
 * Header problems are reported separately from row problems: when a
 * required column is missing from the header, the rows cannot be
 * checked against the schema at all, so in that case totalRows is 0
 * and errors is empty — fix the header first. An unexpected extra
 * column is a header error too, but it does not stop row validation.
 */
final class ValidationResult
{
    /**
     * @param string[]    $headerErrors
     * @param RowError[]  $errors
     */
    public function __construct(
        public readonly int $totalRows,
        public readonly int $validRows,
        public readonly int $invalidRows,
        public readonly array $headerErrors,
        public readonly array $errors,
    ) {
    }

    /**
     * True only when the header is clean and every row is valid.
     */
    public function isValid(): bool
    {
        return $this->headerErrors === [] && $this->invalidRows === 0;
    }

    /**
     * @return array{
     *     totalRows: int,
     *     validRows: int,
     *     invalidRows: int,
     *     headerErrors: string[],
     *     errors: array<int, array{line: int, column: string, value: string|null, message: string}>
     * }
     */
    public function toArray(): array
    {
        return [
            'totalRows' => $this->totalRows,
            'validRows' => $this->validRows,
            'invalidRows' => $this->invalidRows,
            'headerErrors' => $this->headerErrors,
            'errors' => array_map(
                static fn (RowError $error): array => $error->toArray(),
                $this->errors,
            ),
        ];
    }
}
