# Contributing to php-education-csv-import

Thank you for considering a contribution. This project is maintained by
Noor Infotech & Software Solutions, and contributions that make CSV
validation more correct and easier to use are welcome.

## How to contribute

1. Fork the repository and create a branch for your change.
2. Make the change, with tests for any new or changed behaviour.
3. Run the test suite: `composer test` (or `vendor/bin/phpunit`).
4. Open a pull request against `main`, describing what changed and why.

## Rules for this project

- **Validation only.** This library never writes to a database, never
  modifies the file it reads, and never imports anything anywhere.
  Do not add import, export, or database features.
- **The schema belongs to the caller.** Never hard-code field names,
  column orders, or values for a particular school, college, or
  product. New checks must work through the caller-defined schema.
- **Every check needs a test with hand-computed expected values.**
  Show the working in a comment, as the existing tests do — including
  the exact error message and line number.
- **Error messages name the column and the problem.** A message that
  does not say which column failed and why is not finished.
- **No real people's data.** Examples and tests must use fictional
  names, admission numbers, phone numbers, and email addresses.
  Never commit real student, staff, or customer details.

## Code style

- PHP 8.2+, `declare(strict_types=1)` in every file.
- PSR-4, namespace `NoorInfotech\CsvImport`.
- Keep the public API small and backwards compatible within a major version.

## Reporting a problem

Open an issue with a small reproduction: the CSV, the schema, the
output you got, and the output you expected, with your working. For
security issues, see [SECURITY.md](SECURITY.md) — report them privately.
