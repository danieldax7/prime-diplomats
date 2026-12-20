
<?php

require_once __DIR__ . '/../../app/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');

$tables = [
    'registrations',
    'registration_participants',
    'trainings',
    'participants',
    'invoices',
    'payments',
    'payment_verifications',
    'payment_channels'
];

foreach ($tables as $table) {
    echo "\n====================================\n";
    echo "TABLE: {$table}\n";
    echo "====================================\n";

    $stmt = db()->query("SHOW COLUMNS FROM `$table`");

    foreach ($stmt->fetchAll() as $column) {
        echo $column['Field']
            . ' | ' . $column['Type']
            . ' | Null: ' . $column['Null']
            . ' | Default: ' . ($column['Default'] ?? 'NULL')
            . ' | Key: ' . $column['Key']
            . "\n";
    }
}
