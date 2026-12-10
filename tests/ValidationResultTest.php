<?php

declare(strict_types=1);

namespace NoorInfotech\CsvImport\Tests;

use NoorInfotech\CsvImport\RowError;
use NoorInfotech\CsvImport\ValidationResult;
use PHPUnit\Framework\TestCase;

final class ValidationResultTest extends TestCase
{
    public function testValidResult(): void
    {
        $result = new ValidationResult(2, 2, 0, [], []);

        $this->assertTrue($result->isValid());
        $this->assertSame([
            'totalRows' => 2,
            'validRows' => 2,
            'invalidRows' => 0,
            'headerErrors' => [],
            'errors' => [],
        ], $result->toArray());
    }

    public function testInvalidRowsMakeResultInvalid(): void
    {
        $result = new ValidationResult(2, 1, 1, [], [
            new RowError(3, 'dob', '31-02-2016', "Column 'dob' must be a date."),
        ]);

        $this->assertFalse($result->isValid());
        $this->assertSame([
            ['line' => 3, 'column' => 'dob', 'value' => '31-02-2016', 'message' => "Column 'dob' must be a date."],
        ], $result->toArray()['errors']);
    }

    public function testHeaderErrorsMakeResultInvalidEvenWithNoRows(): void
    {
        $result = new ValidationResult(0, 0, 0, ["Missing required column 'dob' in the header."], []);

        $this->assertFalse($result->isValid());
    }

    public function testHeaderErrorsAloneDoNotMakeRowsInvalid(): void
    {
        // An unexpected extra column is a header error, but the rows
        // themselves can still all be valid.
        $result = new ValidationResult(1, 1, 0, ["Unexpected column 'guardian' in the header."], []);

        $this->assertFalse($result->isValid());
        $this->assertSame(1, $result->validRows);
        $this->assertSame(0, $result->invalidRows);
    }
}
