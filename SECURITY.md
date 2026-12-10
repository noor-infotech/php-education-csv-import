# Security Policy

## Reporting a vulnerability

If you find a security issue in php-education-csv-import, please report it
privately instead of opening a public issue.

Email: **info@noorinfotech.co.in** with the subject
"Security: php-education-csv-import".

Please include:

- What the issue is and where it is (file and line, if you know it).
- A small reproduction, if you have one.
- What you think the impact is.

We will acknowledge your report, investigate, and fix it before
disclosing anything publicly.

## Scope

This library reads CSV files the caller supplies and validates their
contents. It does not store data, make network requests, or write to
any system. A security report should therefore be about the code in
this repository — for example, an input that crashes the library, a
file that makes it use unbounded memory, or a check that can be
bypassed to report bad data as valid.

## What this library does not protect

This library checks the shape of CSV data, not whether the data is
true: it cannot confirm that a name belongs to a real student, that
a phone number belongs to a real person, or that an admission number
exists in your system. Those checks belong to your application.
