<?php

declare(strict_types=1);

namespace NoorInfotech\CsvImport\Tests;

use InvalidArgumentException;
use NoorInfotech\CsvImport\CsvValidator;
use PHPUnit\Framework\TestCase;

/**
 * All names, admission numbers, phone numbers and email addresses
 * below are fictional — invented for these tests. They are not any
 * real person's details.
 */
final class CsvValidatorTest extends TestCase
{
    /** @var string[] */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        parent::tearDown();
    }

    private function writeCsv(string $content): string
    {
        $file = tempnam(sys_get_temp_dir(), 'csv-import-test-');
        file_put_contents($file, $content);
        $this->tempFiles[] = $file;

        return $file;
    }

    /** @return array<string, array{required?: bool, type?: string, format?: string, values?: array<int, string>, unique?: bool}> */
    private function studentSchema(): array
    {
        return [
            'admission_no' => ['required' => true, 'type' => 'string', 'unique' => true],
            'name' => ['required' => true, 'type' => 'string'],
            'dob' => ['required' => true, 'type' => 'date'],
            'class' => ['required' => true, 'type' => 'int'],
            'mobile' => ['required' => false, 'type' => 'phone', 'unique' => true],
            'email' => ['required' => false, 'type' => 'email'],
        ];
    }

    private function studentsCsv(): string
    {
        return "admission_no,name,dob,class,mobile,email\n"
            . "A001,Aarav Sharma,12-05-2015,5,9876543210,aarav@example.com\n"
            . "A002,Meera Patel,2014-08-23,4,9123456789,meera@example.com\n"
            . "A003,Rohan Verma,31-02-2016,6,98765,rohan@example\n"
            . "A004,Sana Khan,10-01-2015,5,9876543210,sana@example.com\n";
    }

    public function testValidFilePasses(): void
    {
        $file = $this->writeCsv(
            "admission_no,name,dob,class,mobile,email\n"
            . "A001,Aarav Sharma,12-05-2015,5,9876543210,aarav@example.com\n"
            . "A002,Meera Patel,2014-08-23,4,9123456789,meera@example.com\n",
        );

        $result = CsvValidator::validate($file, $this->studentSchema());

        $this->assertTrue($result->isValid());
        $this->assertSame(2, $result->totalRows);
        $this->assertSame(2, $result->validRows);
        $this->assertSame(0, $result->invalidRows);
        $this->assertSame([], $result->headerErrors);
        $this->assertSame([], $result->errors);
    }

    public function testWorkedExampleEndToEnd(): void
    {
        // 4 rows: rows 1 and 2 are valid; row 3 has a bad date, a bad
        // phone and a bad email; row 4 repeats row 1's mobile number.
        $result = CsvValidator::validate($this->writeCsv($this->studentsCsv()), $this->studentSchema());

        $this->assertFalse($result->isValid());
        $this->assertSame(4, $result->totalRows);
        $this->assertSame(2, $result->validRows);
        $this->assertSame(2, $result->invalidRows);
        $this->assertSame([], $result->headerErrors);
        $this->assertCount(4, $result->errors);

        $this->assertSame([
            ['line' => 4, 'column' => 'dob', 'value' => '31-02-2016',
             'message' => "Column 'dob' must be a date in DD-MM-YYYY or YYYY-MM-DD format, got '31-02-2016'."],
            ['line' => 4, 'column' => 'mobile', 'value' => '98765',
             'message' => "Column 'mobile' must be a 10-digit Indian mobile number starting with 6-9 (an optional +91 or 91 prefix is allowed), got '98765'."],
            ['line' => 4, 'column' => 'email', 'value' => 'rohan@example',
             'message' => "Column 'email' must be a valid email address, got 'rohan@example'."],
            ['line' => 5, 'column' => 'mobile', 'value' => '9876543210',
             'message' => "Column 'mobile' has a duplicate value '9876543210' (first seen on line 2)."],
        ], $result->toArray()['errors']);
    }

    public function testHeaderMissingRequiredColumnStopsValidation(): void
    {
        $file = $this->writeCsv("admission_no,name,class\nA001,Aarav Sharma,5\n");

        $result = CsvValidator::validate($file, $this->studentSchema());

        $this->assertFalse($result->isValid());
        $this->assertSame(["Missing required column 'dob' in the header.", "Missing required column 'mobile' in the header.", "Missing required column 'email' in the header."], $result->headerErrors);
        $this->assertSame(0, $result->totalRows);
        $this->assertSame([], $result->errors);
    }

    public function testHeaderExtraColumnIsReportedButRowsStillValidated(): void
    {
        $file = $this->writeCsv(
            "admission_no,name,dob,class,mobile,email,guardian\n"
            . "A001,Aarav Sharma,12-05-2015,5,9876543210,aarav@example.com,Vikram Sharma\n",
        );

        $result = CsvValidator::validate($file, $this->studentSchema());

        $this->assertFalse($result->isValid());
        $this->assertSame(["Unexpected column 'guardian' in the header."], $result->headerErrors);
        $this->assertSame(1, $result->totalRows);
        $this->assertSame(1, $result->validRows);
    }

    public function testHeaderExtraColumnAllowedByOption(): void
    {
        $file = $this->writeCsv(
            "admission_no,name,dob,class,mobile,email,guardian\n"
            . "A001,Aarav Sharma,12-05-2015,5,9876543210,aarav@example.com,Vikram Sharma\n",
        );

        $result = CsvValidator::validate($file, $this->studentSchema(), ['allowExtraColumns' => true]);

        $this->assertTrue($result->isValid());
        $this->assertSame([], $result->headerErrors);
    }

    public function testEmptyFileHasHeaderError(): void
    {
        $result = CsvValidator::validate($this->writeCsv(''), $this->studentSchema());

        $this->assertFalse($result->isValid());
        $this->assertSame(['The file is empty — no header row was found.'], $result->headerErrors);
        $this->assertSame(0, $result->totalRows);
    }

    public function testFileNotFoundThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("CSV file not found or not readable: '/no/such/file.csv'.");

        CsvValidator::validate('/no/such/file.csv', $this->studentSchema());
    }

    public function testRequiredFieldEmptyIsAnError(): void
    {
        $file = $this->writeCsv("admission_no,name,dob,class,mobile,email\nA001,,12-05-2015,5,,\n");

        $result = CsvValidator::validate($file, $this->studentSchema());

        $this->assertSame(1, $result->invalidRows);
        $this->assertSame([
            ['line' => 2, 'column' => 'name', 'value' => '',
             'message' => "Column 'name' is required but is empty."],
        ], $result->toArray()['errors']);
    }

    public function testOptionalEmptyFieldsPass(): void
    {
        $file = $this->writeCsv("admission_no,name,dob,class,mobile,email\nA001,Aarav Sharma,12-05-2015,5,,\n");

        $result = CsvValidator::validate($file, $this->studentSchema());

        $this->assertTrue($result->isValid());
    }

    public function testIntAcceptsNegativeAndPlus(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("n\n-3\n+7\n0\n"),
            ['n' => ['type' => 'int']],
        );

        $this->assertTrue($result->isValid());
        $this->assertSame(3, $result->totalRows);
    }

    public function testIntRejectsDecimalAndText(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("n\n5.5\nabc\n"),
            ['n' => ['type' => 'int']],
        );

        $this->assertSame(2, $result->invalidRows);
        $this->assertSame("Column 'n' must be a whole number, got '5.5'.", $result->errors[0]->message);
        $this->assertSame("Column 'n' must be a whole number, got 'abc'.", $result->errors[1]->message);
    }

    public function testFloatAcceptsDecimalsAndIntegers(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("amount\n250.50\n100\n"),
            ['amount' => ['type' => 'float']],
        );

        $this->assertTrue($result->isValid());
    }

    public function testFloatRejectsText(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("amount\nten\n"),
            ['amount' => ['type' => 'float']],
        );

        $this->assertSame("Column 'amount' must be a number, got 'ten'.", $result->errors[0]->message);
    }

    public function testDateAcceptsDmyAndIso(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("dob\n12-05-2015\n2014-08-23\n"),
            ['dob' => ['type' => 'date']],
        );

        $this->assertTrue($result->isValid());
    }

    public function testDateRejectsImpossibleDay(): void
    {
        // 31 February does not exist — it must not roll over to March.
        $result = CsvValidator::validate(
            $this->writeCsv("dob\n31-02-2016\n"),
            ['dob' => ['type' => 'date']],
        );

        $this->assertSame("Column 'dob' must be a date in DD-MM-YYYY or YYYY-MM-DD format, got '31-02-2016'.", $result->errors[0]->message);
    }

    public function testDateRejectsWrongSeparator(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("dob\n12/05/2015\n"),
            ['dob' => ['type' => 'date']],
        );

        $this->assertSame(1, $result->invalidRows);
    }

    public function testDateWithExplicitFormat(): void
    {
        $schema = ['dob' => ['type' => 'date', 'format' => 'Y/m/d']];

        $valid = CsvValidator::validate($this->writeCsv("dob\n2015/05/12\n"), $schema);
        $this->assertTrue($valid->isValid());

        $invalid = CsvValidator::validate($this->writeCsv("dob\n12-05-2015\n"), $schema);
        $this->assertSame("Column 'dob' must be a date in the format Y/m/d, got '12-05-2015'.", $invalid->errors[0]->message);
    }

    public function testEmailValidAndInvalid(): void
    {
        $valid = CsvValidator::validate(
            $this->writeCsv("email\naarav@example.com\n"),
            ['email' => ['type' => 'email']],
        );
        $this->assertTrue($valid->isValid());

        $invalid = CsvValidator::validate(
            $this->writeCsv("email\nrohan@example\nnot-an-email\n"),
            ['email' => ['type' => 'email']],
        );
        $this->assertSame(2, $invalid->invalidRows);
        $this->assertSame("Column 'email' must be a valid email address, got 'rohan@example'.", $invalid->errors[0]->message);
        $this->assertSame("Column 'email' must be a valid email address, got 'not-an-email'.", $invalid->errors[1]->message);
    }

    public function testPhonePlainTenDigits(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("mobile\n9876543210\n"),
            ['mobile' => ['type' => 'phone']],
        );

        $this->assertTrue($result->isValid());
    }

    public function testPhonePlus91Prefix(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("mobile\n+919876543210\n"),
            ['mobile' => ['type' => 'phone']],
        );

        $this->assertTrue($result->isValid());
    }

    public function testPhone91PrefixWithoutPlus(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("mobile\n919876543210\n"),
            ['mobile' => ['type' => 'phone']],
        );

        $this->assertTrue($result->isValid());
    }

    public function testPhoneSpacesAndHyphensIgnored(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("mobile\n+91 98765 43210\n98765-43210\n"),
            ['mobile' => ['type' => 'phone']],
        );

        $this->assertTrue($result->isValid());
    }

    public function testPhoneTooShortRejected(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("mobile\n98765\n"),
            ['mobile' => ['type' => 'phone']],
        );

        $this->assertSame("Column 'mobile' must be a 10-digit Indian mobile number starting with 6-9 (an optional +91 or 91 prefix is allowed), got '98765'.", $result->errors[0]->message);
    }

    public function testPhoneStartingWithFiveRejected(): void
    {
        // Indian mobile numbers start with 6, 7, 8 or 9.
        $result = CsvValidator::validate(
            $this->writeCsv("mobile\n5123456789\n"),
            ['mobile' => ['type' => 'phone']],
        );

        $this->assertSame(1, $result->invalidRows);
    }

    public function testPhoneStartingWithZeroRejected(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("mobile\n0987654321\n"),
            ['mobile' => ['type' => 'phone']],
        );

        $this->assertSame(1, $result->invalidRows);
    }

    public function testEnumValidAndInvalid(): void
    {
        $schema = ['gender' => ['type' => 'enum', 'values' => ['Male', 'Female', 'Other']]];

        $valid = CsvValidator::validate($this->writeCsv("gender\nFemale\n"), $schema);
        $this->assertTrue($valid->isValid());

        $invalid = CsvValidator::validate($this->writeCsv("gender\nmale\n"), $schema);
        $this->assertSame("Column 'gender' must be one of: Male, Female, Other, got 'male'.", $invalid->errors[0]->message);
    }

    public function testStringTypeAcceptsAnyText(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("note\n\"anything goes, really!\"\n"),
            ['note' => ['type' => 'string']],
        );

        $this->assertTrue($result->isValid());
    }

    public function testDuplicateDetectionNamesFirstSeenLine(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("admission_no,name\nA001,Aarav Sharma\nA002,Meera Patel\nA001,Rohan Verma\n"),
            ['admission_no' => ['required' => true, 'type' => 'string', 'unique' => true], 'name' => ['type' => 'string']],
        );

        $this->assertSame(1, $result->invalidRows);
        $this->assertSame(4, $result->errors[0]->line);
        $this->assertSame("Column 'admission_no' has a duplicate value 'A001' (first seen on line 2).", $result->errors[0]->message);
    }

    public function testDuplicateCheckIgnoresEmptyOptionalValues(): void
    {
        // Two empty optional cells are not duplicates of each other.
        $result = CsvValidator::validate(
            $this->writeCsv("admission_no,mobile\nA001,\nA002,\n"),
            ['admission_no' => ['type' => 'string'], 'mobile' => ['type' => 'phone', 'unique' => true]],
        );

        $this->assertTrue($result->isValid());
    }

    public function testDuplicateCheckIgnoresInvalidValues(): void
    {
        // A value that fails its type check is not recorded, so two
        // identical bad values each get a type error, not a duplicate error.
        $result = CsvValidator::validate(
            $this->writeCsv("mobile\n123\n123\n"),
            ['mobile' => ['type' => 'phone', 'unique' => true]],
        );

        $this->assertCount(2, $result->errors);
        $this->assertStringContainsString('must be a 10-digit', $result->errors[0]->message);
        $this->assertStringContainsString('must be a 10-digit', $result->errors[1]->message);
    }

    public function testMaxRowsThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The file has more than 2 data rows (maxRows is 2).');

        CsvValidator::validate(
            $this->writeCsv("n\n1\n2\n3\n"),
            ['n' => ['type' => 'int']],
            ['maxRows' => 2],
        );
    }

    public function testMaxRowsExactlyAtLimitPasses(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("n\n1\n2\n"),
            ['n' => ['type' => 'int']],
            ['maxRows' => 2],
        );

        $this->assertTrue($result->isValid());
        $this->assertSame(2, $result->totalRows);
    }

    public function testEmptyLinesSkippedAndLineNumbersStayPhysical(): void
    {
        // The blank line is line 3; the bad row is on physical line 4.
        $result = CsvValidator::validate(
            $this->writeCsv("n\n1\n\nabc\n"),
            ['n' => ['type' => 'int']],
        );

        $this->assertSame(2, $result->totalRows);
        $this->assertSame(1, $result->invalidRows);
        $this->assertSame(4, $result->errors[0]->line);
    }

    public function testRowWithTooManyValuesIsAnError(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("n,name\n1,Aarav,extra\n"),
            ['n' => ['type' => 'int'], 'name' => ['type' => 'string']],
        );

        $this->assertSame(1, $result->invalidRows);
        $this->assertSame('(row)', $result->errors[0]->column);
        $this->assertSame('Row has 3 values but the header has 2 columns.', $result->errors[0]->message);
    }

    public function testRowWithTooFewValuesTriggersRequiredError(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("n,name\n1\n"),
            ['n' => ['type' => 'int'], 'name' => ['required' => true, 'type' => 'string']],
        );

        $this->assertSame(1, $result->invalidRows);
        $this->assertSame("Column 'name' is required but is empty.", $result->errors[0]->message);
    }

    public function testUnknownTypeThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Unknown type 'boolean' for column 'n'");

        CsvValidator::validate(
            $this->writeCsv("n\n1\n"),
            ['n' => ['type' => 'boolean']],
        );
    }

    public function testEmptySchemaThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The schema must not be empty');

        CsvValidator::validate($this->writeCsv("n\n1\n"), []);
    }

    public function testEnumWithoutValuesThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Column 'gender' is an enum, so its schema must list a non-empty 'values' array.");

        CsvValidator::validate(
            $this->writeCsv("gender\nFemale\n"),
            ['gender' => ['type' => 'enum']],
        );
    }

    public function testBadMaxRowsThrows(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Option 'maxRows' must be a positive integer");

        CsvValidator::validate(
            $this->writeCsv("n\n1\n"),
            ['n' => ['type' => 'int']],
            ['maxRows' => 0],
        );
    }

    public function testCustomDelimiter(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("n;name\n1;Aarav Sharma\n"),
            ['n' => ['type' => 'int'], 'name' => ['type' => 'string']],
            ['delimiter' => ';'],
        );

        $this->assertTrue($result->isValid());
    }

    public function testDuplicateHeaderNameStopsValidation(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("n,n\n1,2\n"),
            ['n' => ['type' => 'int']],
        );

        $this->assertFalse($result->isValid());
        $this->assertSame(["The header lists column 'n' 2 times — column names must be unique."], $result->headerErrors);
        $this->assertSame(0, $result->totalRows);
    }

    public function testQuotedFieldsWithCommas(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("n,name\n1,\"Sharma, Aarav\"\n"),
            ['n' => ['type' => 'int'], 'name' => ['type' => 'string']],
        );

        $this->assertTrue($result->isValid());
        $this->assertSame(1, $result->totalRows);
    }

    public function testValuesAreTrimmed(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("n\n  5  \n"),
            ['n' => ['type' => 'int']],
        );

        $this->assertTrue($result->isValid());
    }

    public function testHeaderWithSpacesIsTrimmed(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv(" n , name \n1,Aarav Sharma\n"),
            ['n' => ['type' => 'int'], 'name' => ['type' => 'string']],
        );

        $this->assertTrue($result->isValid());
    }

    public function testToArrayShape(): void
    {
        $result = CsvValidator::validate(
            $this->writeCsv("n\nabc\n"),
            ['n' => ['type' => 'int']],
        );

        $this->assertSame([
            'totalRows' => 1,
            'validRows' => 0,
            'invalidRows' => 1,
            'headerErrors' => [],
            'errors' => [
                ['line' => 2, 'column' => 'n', 'value' => 'abc',
                 'message' => "Column 'n' must be a whole number, got 'abc'."],
            ],
        ], $result->toArray());
    }
}
