# php-education-csv-import

A small, framework-free PHP library for validating education CSV files
row by row — student lists, fee records, exam marks — against a schema
**you** define, with per-row errors that say exactly which line, which
column, and what is wrong.

Give it a file and a schema, and it tells you which rows are good and
which need fixing, so a school office can correct the bad rows instead
of re-doing the whole file. It works in plain PHP, Laravel, WordPress,
or any other PHP project. There is no framework dependency and no
configuration.

> This is **validation only**. It never writes to a database, never
> modifies the file it reads, and never imports anything anywhere.

## Features

- **Caller-defined schema** — column names, required fields, types,
  allowed values, and uniqueness are all yours to define. Nothing
  about any particular school, college, or product is hard-coded.
- **Per-row errors with line numbers** — line 1 is the header, so the
  first data row is line 2. Every error names the column and the
  problem.
- **Header validation** — missing required columns, unexpected extra
  columns, duplicate or empty column names.
- **Column types** — `string`, `int`, `float`, `date`, `email`,
  `phone`, `enum`.
- **Dates** — DD-MM-YYYY or ISO YYYY-MM-DD by default, or an exact
  format you supply. Impossible dates such as 31-02-2016 are rejected
  instead of rolling over.
- **Indian mobile numbers** — 10 digits starting with 6–9, with an
  optional `+91` or `91` prefix; spaces and hyphens are ignored.
- **Duplicate detection** — mark a column `unique` and a repeated
  value is reported with the line it first appeared on.
- **Streaming** — the file is read one row at a time, so a large file
  is never loaded into memory.
- **`maxRows`, custom delimiter, `allowExtraColumns`** options.

## Requirements

- PHP 8.2 or newer
- Composer

## Installation

```
composer require noor-infotech/php-education-csv-import
```

## Usage

### Worked example: a fictional student list

All names, admission numbers, phone numbers, and email addresses here
are fictional — invented for this example. They are not any real
person's details.

The file `students.csv`:

```csv
admission_no,name,dob,class,mobile,email
A001,Aarav Sharma,12-05-2015,5,9876543210,aarav@example.com
A002,Meera Patel,2014-08-23,4,9123456789,meera@example.com
A003,Rohan Verma,31-02-2016,6,98765,rohan@example
A004,Sana Khan,10-01-2015,5,9876543210,sana@example.com
```

The code:

```php
use NoorInfotech\CsvImport\CsvValidator;

$result = CsvValidator::validate('students.csv', [
    'admission_no' => ['required' => true, 'type' => 'string', 'unique' => true],
    'name'         => ['required' => true, 'type' => 'string'],
    'dob'          => ['required' => true, 'type' => 'date'],
    'class'        => ['required' => true, 'type' => 'int'],
    'mobile'       => ['required' => false, 'type' => 'phone', 'unique' => true],
    'email'        => ['required' => false, 'type' => 'email'],
]);
```

The result, row by row:

- **Line 2 (A001)** — valid.
- **Line 3 (A002)** — valid. The date of birth is in ISO format,
  which is accepted alongside DD-MM-YYYY.
- **Line 4 (A003)** — invalid, three errors: the date 31-02-2016
  does not exist; the mobile number has only 5 digits; the email has
  no domain ending.
- **Line 5 (A004)** — invalid, one error: the mobile number
  9876543210 is a duplicate of line 2.

`$result->toArray()` returns exactly:

```php
[
    'totalRows' => 4,
    'validRows' => 2,
    'invalidRows' => 2,
    'headerErrors' => [],
    'errors' => [
        [
            'line' => 4,
            'column' => 'dob',
            'value' => '31-02-2016',
            'message' => "Column 'dob' must be a date in DD-MM-YYYY or YYYY-MM-DD format, got '31-02-2016'.",
        ],
        [
            'line' => 4,
            'column' => 'mobile',
            'value' => '98765',
            'message' => "Column 'mobile' must be a 10-digit Indian mobile number starting with 6-9 (an optional +91 or 91 prefix is allowed), got '98765'.",
        ],
        [
            'line' => 4,
            'column' => 'email',
            'value' => 'rohan@example',
            'message' => "Column 'email' must be a valid email address, got 'rohan@example'.",
        ],
        [
            'line' => 5,
            'column' => 'mobile',
            'value' => '9876543210',
            'message' => "Column 'mobile' has a duplicate value '9876543210' (first seen on line 2).",
        ],
    ],
]
```

### What `validate()` returns

```php
[
    'totalRows' => 4,      // data rows checked (the header is not a row)
    'validRows' => 2,
    'invalidRows' => 2,
    'headerErrors' => [],  // problems with the header itself
    'errors' => [ /* one entry per problem: line, column, value, message */ ],
]
```

`$result->isValid()` is true only when the header is clean and every
row is valid. The same data is available as objects:
`$result->errors` is a list of `RowError` objects with `line`,
`column`, `value`, and `message` properties.

### The schema

Each column in the schema is an array of rules:

| Rule | Default | Meaning |
| --- | --- | --- |
| `required` | `false` | The cell must not be empty. |
| `type` | `'string'` | `string`, `int`, `float`, `date`, `email`, `phone`, or `enum`. |
| `format` | — | Date only: an exact PHP date format, e.g. `'d-m-Y'`. Without it, a date must be DD-MM-YYYY or YYYY-MM-DD. |
| `values` | — | Enum only: the allowed values, e.g. `['Male', 'Female', 'Other']`. |
| `unique` | `false` | The value must not repeat in another row of the same file. |

An unknown type, an empty schema, or an enum without `values` throws
`InvalidArgumentException` — the schema itself is checked before the
file is read.

A few details worth knowing:

- **Empty lines are skipped** and do not count as rows, but line
  numbers stay physical — an error after a blank line still reports
  its real line number.
- **A missing required column stops row validation.** The header
  cannot be mapped to the schema, so the result reports the header
  errors with `totalRows` 0. Fix the header first.
- **An unexpected extra column does not stop row validation.** It is
  reported in `headerErrors` and the rows are still checked. Pass
  `'allowExtraColumns' => true` to allow extra columns silently.
- **Duplicate checks only see valid values.** A value that fails its
  own type check is not recorded, so two identical bad values each
  get a type error, not a duplicate error. Empty optional values are
  never counted as duplicates.

### Options

```php
$result = CsvValidator::validate($path, $schema, [
    'delimiter' => ';',            // default ','
    'enclosure' => '"',            // default '"'
    'escape' => '\\',              // default '\\'
    'maxRows' => 5000,             // throw if the file has more data rows
    'allowExtraColumns' => true,   // default false
]);
```

## What this library does not do

- **No database import.** It validates; your application decides
  what to do with the valid rows.
- **No Excel files.** CSV only in v0.1.0.
- **No fixed education schema.** There is no built-in student or fee
  format — the schema is defined by the caller, for their own data.
- **No truth checks.** It checks the shape of the data, not whether
  the data is true: it cannot confirm a name belongs to a real
  student or a phone number belongs to a real person.

## Examples

See [`examples/basic-usage.php`](examples/basic-usage.php) for a
runnable plain-PHP example using the student list above. Run it after
installing dependencies:

```
composer install
php examples/basic-usage.php
```

## Roadmap

- **v0.1.0** — this release: row-by-row validation, header checks,
  seven column types, duplicate detection, streaming reads.
- **v1.0.0** — once the library has been used in real projects and
  any rough edges are fixed.

## Contributing

Contributions are welcome. Please read [CONTRIBUTING.md](CONTRIBUTING.md)
before opening a pull request. In particular: validation only, no
database or import features; the schema belongs to the caller; every
check needs a test with hand-computed values; and examples must use
fictional data only.

## Security

If you find a security issue, please read [SECURITY.md](SECURITY.md)
and report it privately instead of opening a public issue.

## Licence

MIT — see [LICENSE](LICENSE).

## Support

- Email: info@noorinfotech.co.in
- Website: https://noorinfotech.co.in
