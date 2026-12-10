<?php

declare(strict_types=1);

// Run after installing dependencies:
//     composer install
//     php examples/basic-usage.php
//
// If dependencies are not installed yet, the src/ files are loaded
// directly instead — the example works either way.

$autoload = __DIR__ . '/../vendor/autoload.php';

if (is_file($autoload)) {
    require $autoload;
} else {
    foreach (glob(__DIR__ . '/../src/*.php') as $file) {
        require $file;
    }
}

use NoorInfotech\CsvImport\CsvValidator;

// All names, admission numbers, phone numbers and email addresses in
// this example are fictional — invented for demonstration. They are
// not any real person's details.

// --- A fictional student list, with two bad rows in it ---
$csv = <<<'CSV'
admission_no,name,dob,class,mobile,email
A001,Aarav Sharma,12-05-2015,5,9876543210,aarav@example.com
A002,Meera Patel,2014-08-23,4,9123456789,meera@example.com
A003,Rohan Verma,31-02-2016,6,98765,rohan@example
A004,Sana Khan,10-01-2015,5,9876543210,sana@example.com
CSV;

$path = tempnam(sys_get_temp_dir(), 'students-') . '.csv';
file_put_contents($path, $csv);

$result = CsvValidator::validate($path, [
    'admission_no' => ['required' => true, 'type' => 'string', 'unique' => true],
    'name' => ['required' => true, 'type' => 'string'],
    'dob' => ['required' => true, 'type' => 'date'],
    'class' => ['required' => true, 'type' => 'int'],
    'mobile' => ['required' => false, 'type' => 'phone', 'unique' => true],
    'email' => ['required' => false, 'type' => 'email'],
]);

unlink($path);

echo 'Valid file: ' . ($result->isValid() ? 'yes' : 'no') . "\n";
echo "Rows checked: {$result->totalRows}, valid: {$result->validRows}, invalid: {$result->invalidRows}\n\n";

foreach ($result->errors as $error) {
    echo "Line {$error->line}, column '{$error->column}': {$error->message}\n";
}

echo "\nFull result:\n";
echo json_encode($result->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
