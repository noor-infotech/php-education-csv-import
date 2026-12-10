# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.0] - 2026-12-10

### Added

- `CsvValidator::validate()` — validate a CSV file row by row against
  a schema defined by the caller, returning a summary and per-row
  errors with 1-based line numbers.
- Header validation: missing required columns, unexpected extra
  columns, duplicate or empty column names.
- Column types: string, int, float, date, email, phone, enum.
- Date checks in DD-MM-YYYY and ISO YYYY-MM-DD by default, or an
  exact format supplied in the schema; impossible dates such as
  31-02-2016 are rejected.
- Indian mobile number checks: 10 digits starting with 6-9, with an
  optional +91 or 91 prefix; spaces and hyphens ignored.
- Duplicate detection within the file on columns marked `unique`.
- `maxRows` option, custom delimiter, and `allowExtraColumns` option.
- Streaming reads with `fgetcsv` — the whole file is never loaded
  into memory.
- `RowError` and `ValidationResult` value objects with `toArray()`.
- PHPUnit tests, GitHub Actions CI for PHP 8.2 and 8.3, README with
  a fully worked example, CONTRIBUTING, SECURITY, and this changelog.
