<?php

declare(strict_types=1);

use Previon\LaravelBase\Testing\TestDatabaseName;

// The Lagoon entrypoint exports .env into the shell, so every value is also in
// $_SERVER, which Laravel reads before $_ENV. Mirror the values phpunit.xml forced
// into $_ENV, or tests would run against the development database and drivers.
foreach ($_ENV as $key => $value) {
    $_SERVER[$key] = $value;
}

require __DIR__.'/../vendor/autoload.php';

// SQLite gives every run its own database already.
if (! in_array($_ENV['DB_CONNECTION'] ?? null, ['mysql', 'mariadb'], true)) {
    return;
}

// phpunit.xml forces "testing", which every concurrent session would share.
try {
    $database = TestDatabaseName::resolve(getenv('TEST_DB_DATABASE') ?: null, dirname(__DIR__));
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
}

$_ENV['DB_DATABASE'] = $_SERVER['DB_DATABASE'] = $database;
putenv("DB_DATABASE={$database}");

// A run without a database server, such as a pipeline step whose tests never query one,
// goes on; a test that does query it fails with Laravel's own connection error.
try {
    TestDatabaseName::createIfMissing(
        $database,
        $_ENV['DB_HOST'],
        (int) (getenv('DB_PORT') ?: 3306),
        $_ENV['DB_USERNAME'],
        $_ENV['DB_PASSWORD'],
    );
} catch (PDOException) {
}
