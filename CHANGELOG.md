# Changelog

## 0.1.0 (2026-12-17)

- `php artisan previon:base` writes the shared files into a project, `--check` lists every one that differs or is missing and exits 1.
- `--check` also requires `PHP_OPCACHE_REVALIDATE_FREQ: 0` in `compose.yml`.
- Shared files: the Lagoon entrypoint, `nginx-laravel.conf` with `/health` and `/up` outside basic auth, `opcache-overrides.ini`, `php-overrides.ini`, `scripts/check-comment-smell.php` and `tests/bootstrap.php`.
- `Previon\LaravelBase\Testing\TestDatabaseName` gives every git worktree its own test database, `testing_<folder>`, overridable with `TEST_DB_DATABASE`.
