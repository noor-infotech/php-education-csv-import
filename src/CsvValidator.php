<?php

declare(strict_types=1);

namespace NoorInfotech\CsvImport;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Validate a CSV file row by row against a schema the caller defines.
 *
 *     $result = CsvValidator::validate('/path/to/students.csv', [
 *         'admission_no' => ['required' => true, 'type' => 'string', 'unique' => true],
 *         'name'         => ['required' => true, 'type' => 'string'],
 *         'dob'          => ['required' => true, 'type' => 'date'],
 *         'class'        => ['required' => true, 'type' => 'int'],
 *         'mobile'       => ['required' => false, 'type' => 'phone'],
 *         'email'        => ['required' => false, 'type' => 'email'],
 *     ]);
 *
 *     $result->isValid();        // true when the header is clean and every row is valid
 *     $result->toArray();        // totals plus one entry per problem, with line numbers
 *
 * The schema is per column:
 *
 * - `required` (bool, default false) — the cell must not be empty.
 * - `type` (string, default 'string') — one of string, int, float, date,
 *   email, phone, enum. An unknown type throws InvalidArgumentException.
 * - `format` (string, date only) — a PHP date format the value must
 *   match exactly, e.g. 'd-m-Y'. When no format is given, a date must
 *   be DD-MM-YYYY or ISO YYYY-MM-DD.
 * - `values` (array, enum only) — the allowed values.
 * - `unique` (bool, default false) — the value must not repeat in
 *   another row of the same file.
 *
 * Options:
 *
 * - `delimiter` (string, default ',') — the CSV field separator.
 * - `enclosure` (string, default '"').
 * - `escape` (string, default '\\').
 * - `maxRows` (int, default no limit) — throw when the file has more
 *   data rows than this.
 * - `allowExtraColumns` (bool, default false) — when false, a column
 *   in the header that is not in the schema is a header error.
 *
 * Line numbers are 1-based and count the header row: the header is
 * line 1, the first data row is line 2. Completely empty lines are
 * skipped and do not count as rows. The file is read one row at a
 * time with fgetcsv, so a large file is never loaded into memory.
 *
 * This is validation only. It never writes to a database, never
 * modifies the file, and never imports anything anywhere.
 */
final class CsvValidator
{
    /** @var string[] */
    public const TYPES = ['string', 'int', 'float', 'date', 'email', 'phone', 'enum'];

    /**
     * @param array<string, array{required?: bool, type?: string, format?: string, values?: array<int, string>, unique?: bool}> $schema
     * @param array{delimiter?: string, enclosure?: string, escape?: string, maxRows?: int, allowExtraColumns?: bool} $options
     */
    public static function validate(string $path, array $schema, array $options = []): ValidationResult
    {
        self::validateSchema($schema);

        $delimiter = $options['delimiter'] ?? ',';
        $enclosure = $options['enclosure'] ?? '"';
        $escape = $options['escape'] ?? '\\';
        $maxRows = $options['maxRows'] ?? null;
        $allowExtraColumns = $options['allowExtraColumns'] ?? false;

        if (! is_string($delimiter) || $delimiter === '' || strlen($delimiter) !== 1) {
            throw new InvalidArgumentException("Option 'delimiter' must be a single character.");
        }

        if ($maxRows !== null && (! is_int($maxRows) || $maxRows < 1)) {
            throw new InvalidArgumentException("Option 'maxRows' must be a positive integer, got " . var_export($maxRows, true) . '.');
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException("CSV file not found or not readable: '{$path}'.");
        }

        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new InvalidArgumentException("CSV file could not be opened: '{$path}'.");
        }

        try {
            $header = fgetcsv($handle, 0, $delimiter, $enclosure, $escape);

            if ($header === false) {
                return new ValidationResult(0, 0, 0, ['The file is empty — no header row was found.'], []);
            }

            $header = array_map(static fn ($cell): string => trim((string) $cell), $header);

            [$headerErrors, $fatalHeader] = self::checkHeader($header, $schema, $allowExtraColumns);

            if ($fatalHeader) {
                return new ValidationResult(0, 0, 0, $headerErrors, []);
            }

            return self::checkRows($handle, $header, $schema, $headerErrors, $delimiter, $enclosure, $escape, $maxRows);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array<string, array{required?: bool, type?: string, format?: string, values?: array<int, string>, unique?: bool}> $schema
     *
     * @throws InvalidArgumentException when the schema itself is wrong.
     */
    private static function validateSchema(array $schema): void
    {
        if ($schema === []) {
            throw new InvalidArgumentException('The schema must not be empty — define at least one column.');
        }

        foreach ($schema as $column => $rules) {
            if (! is_string($column) || trim($column) === '') {
                throw new InvalidArgumentException('Every schema column name must be a non-empty string.');
            }

            if (! is_array($rules)) {
                throw new InvalidArgumentException("The schema for column '{$column}' must be an array of rules.");
            }

            $type = $rules['type'] ?? 'string';

            if (! in_array($type, self::TYPES, true)) {
                throw new InvalidArgumentException(
                    "Unknown type '{$type}' for column '{$column}' — allowed types are: " . implode(', ', self::TYPES) . '.',
                );
            }

            if ($type === 'enum') {
                $values = $rules['values'] ?? null;

                if (! is_array($values) || $values === []) {
                    throw new InvalidArgumentException(
                        "Column '{$column}' is an enum, so its schema must list a non-empty 'values' array.",
                    );
                }
            }

            if (isset($rules['format']) && (! is_string($rules['format']) || trim($rules['format']) === '')) {
                throw new InvalidArgumentException("The 'format' for column '{$column}' must be a non-empty date format string.");
            }
        }
    }

    /**
     * @param string[] $header
     * @param array<string, array{required?: bool, type?: string, format?: string, values?: array<int, string>, unique?: bool}> $schema
     *
     * @return array{0: string[], 1: bool} Header errors, and whether they stop row validation.
     */
    private static function checkHeader(array $header, array $schema, bool $allowExtraColumns): array
    {
        $errors = [];
        $fatal = false;

        foreach ($header as $position => $name) {
            if ($name === '') {
                $errors[] = 'Column ' . ($position + 1) . ' in the header has no name.';
                $fatal = true;
            }
        }

        $counts = array_count_values($header);

        foreach ($counts as $name => $count) {
            if ($name !== '' && $count > 1) {
                $errors[] = "The header lists column '{$name}' {$count} times — column names must be unique.";
                $fatal = true;
            }
        }

        foreach (array_keys($schema) as $column) {
            if (! in_array($column, $header, true)) {
                $errors[] = "Missing required column '{$column}' in the header.";
                $fatal = true;
            }
        }

        if (! $allowExtraColumns) {
            foreach ($header as $name) {
                if ($name !== '' && ! isset($schema[$name])) {
                    $errors[] = "Unexpected column '{$name}' in the header.";
                }
            }
        }

        return [$errors, $fatal];
    }

    /**
     * @param resource $handle
     * @param string[] $header
     * @param array<string, array{required?: bool, type?: string, format?: string, values?: array<int, string>, unique?: bool}> $schema
     * @param string[] $headerErrors
     */
    private static function checkRows(
        $handle,
        array $header,
        array $schema,
        array $headerErrors,
        string $delimiter,
        string $enclosure,
        string $escape,
        ?int $maxRows,
    ): ValidationResult {
        $errors = [];
        $totalRows = 0;
        $invalidRows = 0;
        $line = 1; // the header is line 1
        /** @var array<string, array<string, int>> $seen First line per value, per unique column. */
        $seen = [];

        while (($row = fgetcsv($handle, 0, $delimiter, $enclosure, $escape)) !== false) {
            $line++;

            $cells = array_map(static fn ($cell): string => trim((string) $cell), $row);

            // A completely empty line is skipped — it is not a row.
            $allEmpty = true;

            foreach ($cells as $cell) {
                if ($cell !== '') {
                    $allEmpty = false;
                    break;
                }
            }

            if ($allEmpty) {
                continue;
            }

            $totalRows++;

            if ($maxRows !== null && $totalRows > $maxRows) {
                throw new InvalidArgumentException(
                    "The file has more than {$maxRows} data rows (maxRows is {$maxRows}).",
                );
            }

            $rowErrors = self::checkRow($line, $cells, $header, $schema, $seen);

            if ($rowErrors !== []) {
                $invalidRows++;
                array_push($errors, ...$rowErrors);
            }
        }

        return new ValidationResult(
            $totalRows,
            $totalRows - $invalidRows,
            $invalidRows,
            $headerErrors,
            $errors,
        );
    }

    /**
     * @param string[] $cells
     * @param string[] $header
     * @param array<string, array{required?: bool, type?: string, format?: string, values?: array<int, string>, unique?: bool}> $schema
     * @param array<string, array<string, int>> $seen First line per value, per unique column (updated in place).
     *
     * @return RowError[]
     */
    private static function checkRow(int $line, array $cells, array $header, array $schema, array &$seen): array
    {
        $errors = [];

        if (count($cells) > count($header)) {
            $errors[] = new RowError(
                $line,
                '(row)',
                null,
                'Row has ' . count($cells) . ' values but the header has ' . count($header) . ' columns.',
            );
        }

        foreach ($schema as $column => $rules) {
            $position = array_search($column, $header, true);
            $value = $position !== false && isset($cells[$position]) ? $cells[$position] : '';
            $required = $rules['required'] ?? false;

            if ($value === '') {
                if ($required) {
                    $errors[] = new RowError($line, $column, $value, "Column '{$column}' is required but is empty.");
                }

                continue;
            }

            $typeError = self::typeError($column, $value, $rules);

            if ($typeError !== null) {
                $errors[] = new RowError($line, $column, $value, $typeError);
                continue;
            }

            if (($rules['unique'] ?? false) === true) {
                if (isset($seen[$column][$value])) {
                    $errors[] = new RowError(
                        $line,
                        $column,
                        $value,
                        "Column '{$column}' has a duplicate value '{$value}' (first seen on line {$seen[$column][$value]}).",
                    );
                } else {
                    $seen[$column][$value] = $line;
                }
            }
        }

        return $errors;
    }

    /**
     * Null when the value matches its type, otherwise a specific reason.
     *
     * @param array{required?: bool, type?: string, format?: string, values?: array<int, string>, unique?: bool} $rules
     */
    private static function typeError(string $column, string $value, array $rules): ?string
    {
        $type = $rules['type'] ?? 'string';

        return match ($type) {
            'string' => null,
            'int' => preg_match('/^[+-]?\d+$/', $value) === 1
                ? null
                : "Column '{$column}' must be a whole number, got '{$value}'.",
            'float' => is_numeric($value)
                ? null
                : "Column '{$column}' must be a number, got '{$value}'.",
            'date' => self::isValidDate($value, $rules['format'] ?? null)
                ? null
                : self::dateError($column, $value, $rules['format'] ?? null),
            'email' => filter_var($value, FILTER_VALIDATE_EMAIL) !== false
                ? null
                : "Column '{$column}' must be a valid email address, got '{$value}'.",
            'phone' => self::isValidIndianMobile($value)
                ? null
                : "Column '{$column}' must be a 10-digit Indian mobile number starting with 6-9 (an optional +91 or 91 prefix is allowed), got '{$value}'.",
            'enum' => in_array($value, $rules['values'] ?? [], true)
                ? null
                : "Column '{$column}' must be one of: " . implode(', ', $rules['values'] ?? []) . ", got '{$value}'.",
            default => null, // unreachable — validateSchema rejects unknown types
        };
    }

    private static function dateError(string $column, string $value, ?string $format): string
    {
        if ($format !== null) {
            return "Column '{$column}' must be a date in the format {$format}, got '{$value}'.";
        }

        return "Column '{$column}' must be a date in DD-MM-YYYY or YYYY-MM-DD format, got '{$value}'.";
    }

    /**
     * Strict date check: the value must parse in the given format and
     * format back to exactly the same string, so 31-02-2016 and
     * 2026-13-40 are rejected instead of rolling over.
     */
    private static function isValidDate(string $value, ?string $format): bool
    {
        $formats = $format !== null ? [$format] : ['d-m-Y', 'Y-m-d'];

        foreach ($formats as $candidate) {
            $date = DateTimeImmutable::createFromFormat($candidate, $value);

            if ($date !== false && $date->format($candidate) === $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indian mobile: 10 digits, first digit 6-9. An optional +91 or 91
     * country prefix is allowed, and spaces and hyphens are ignored.
     */
    private static function isValidIndianMobile(string $value): bool
    {
        $digits = preg_replace('/[\s\-]/', '', $value) ?? '';

        if (str_starts_with($digits, '+')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) === 1;
    }
}
