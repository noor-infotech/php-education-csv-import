<?php

declare(strict_types=1);

namespace NoorInfotech\CsvImport\Tests;

use NoorInfotech\CsvImport\RowError;
use PHPUnit\Framework\TestCase;

final class RowErrorTest extends TestCase
{
    public function testToArray(): void
    {
        $error = new RowError(4, 'mobile', '98765', "Column 'mobile' must be a 10-digit Indian mobile number.");

        $this->assertSame([
            'line' => 4,
            'column' => 'mobile',
            'value' => '98765',
            'message' => "Column 'mobile' must be a 10-digit Indian mobile number.",
        ], $error->toArray());
    }

    public function testValueCanBeNull(): void
    {
        $error = new RowError(2, '(row)', null, 'Row has 3 values but the header has 2 columns.');

        $this->assertNull($error->value);
        $this->assertSame(2, $error->line);
        $this->assertSame('(row)', $error->column);
    }

    public function testPropertiesAreReadonly(): void
    {
        $error = new RowError(2, 'name', '', "Column 'name' is required but is empty.");

        $this->assertSame(2, $error->line);
        $this->assertSame('name', $error->column);
        $this->assertSame('', $error->value);
        $this->assertSame("Column 'name' is required but is empty.", $error->message);
    }
}
