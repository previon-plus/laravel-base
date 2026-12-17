<?php

declare(strict_types=1);

namespace Previon\LaravelBase\Testing;

use InvalidArgumentException;
use PDO;

/**
 * Picks the MySQL database a test run uses, so parallel sessions in separate
 * git worktrees do not migrate:fresh each other's tables away mid-run.
 */
final class TestDatabaseName
{
    private const string DEFAULT = 'testing';

    /**
     * MySQL allows 64 characters. --parallel appends "_test_N", so the base
     * name keeps 8 of them free.
     */
    private const int MAX_LENGTH = 56;

    /**
     * @throws InvalidArgumentException when the name could reach a non-test database
     */
    public static function resolve(?string $override, string $projectRoot): string
    {
        $name = match (true) {
            $override !== null && $override !== '' => $override,
            is_file($projectRoot.'/.git') => self::forWorktree(basename($projectRoot)),
            default => self::DEFAULT,
        };

        if (preg_match('/^testing[a-z0-9_]*$/', $name) !== 1 || strlen($name) > self::MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf(
                'Refusing to run tests against database "%s": the name must start with "testing", contain only [a-z0-9_] and be at most %d characters.',
                $name,
                self::MAX_LENGTH,
            ));
        }

        return $name;
    }

    public static function createIfMissing(string $name, string $host, int $port, string $username, string $password): void
    {
        $connection = new PDO("mysql:host={$host};port={$port}", $username, $password);
        $connection->exec("CREATE DATABASE IF NOT EXISTS `{$name}`");
    }

    private static function forWorktree(string $folder): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($folder)), '_');
        $name = self::DEFAULT.'_'.$slug;

        if (strlen($name) <= self::MAX_LENGTH) {
            return $name;
        }

        // A hash of the full name keeps two long folders with a shared prefix apart.
        $hash = hash('crc32b', $slug);

        return rtrim(substr($name, 0, self::MAX_LENGTH - strlen($hash) - 1), '_').'_'.$hash;
    }
}
