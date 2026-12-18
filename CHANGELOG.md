# Changelog

## 0.3.2 (2026-12-18)

- `lagoon/wait-for-valkey.sh` waits for the Redis connection Laravel resolves for Horizon, read from the project's configuration and `.env` files. It falls back to `REDIS_HOST` and `REDIS_PORT` only when Laravel cannot tell, and says so on stderr.

## 0.3.1 (2026-12-18)

- Projects whose `composer.json` allows PHP below 8.4 get a `pint.json` that keeps the parentheses around `new` before a member access, since the shorter form does not parse on PHP 8.3.
- Shared worker files for projects with a `horizon` or `scheduler` service: `lagoon/horizon.dockerfile`, `lagoon/scheduler.dockerfile`, `lagoon/worker-php.ini` and `lagoon/wait-for-valkey.sh`. The workers start once Valkey answers, at most after `VALKEY_WAIT_SECONDS` (60).
- `previon:base` lists missing `@commitlint/cli` and `@commitlint/config-conventional` in `package.json` as a step to do by hand.
- The README notes that the git hooks are only active after `npx husky`, since `.npmrc` skips install scripts.

## 0.3.0 (2026-12-17)

- Shared files: the git hooks `.husky/pre-commit` and `.husky/commit-msg`, `commitlint.config.js`, `pint.json`, `.editorconfig`, `.prettierrc`, `.gitattributes` and `.npmrc`.
- `previon:base` writes the git hooks as 755, also where a project lacks them.
- `pint.json` drops the parentheses around `new` expressions without arguments, so adopting it reformats a project once.

## 0.2.1 (2026-12-17)

- `tests/bootstrap.php` no longer stops the run when the database server is unreachable. Tests that query it fail with Laravel's connection error.

## 0.2.0 (2026-12-17)

- Supports PHP 8.3 and Laravel 12.
- `extra.previon-base.except` in a project's `composer.json` leaves shared files out of writing and checking.
- `tests/bootstrap.php` leaves SQLite test databases alone.
- `previon:base` writes only the files that differ, names them, and lists what is left to do by hand. It exits 1 while anything is.
- `--check` also fails for a shared `lagoon/` file that no dockerfile copies, for a `docker-compose.yml`, and for an exclusion of a file the package does not ship.
- The upload limits are defaults that `PHP_UPLOAD_MAX_FILESIZE`, `PHP_MAX_FILE_UPLOADS`, `PHP_POST_MAX_SIZE` and `NGINX_CLIENT_MAX_BODY_SIZE` override.

## 0.1.0 (2026-12-17)

- `php artisan previon:base` writes the shared files into a project, `--check` lists every one that differs or is missing and exits 1.
- `--check` also requires `PHP_OPCACHE_REVALIDATE_FREQ: 0` in `compose.yml`.
- Shared files: the Lagoon entrypoint, `nginx-laravel.conf` with `/health` and `/up` outside basic auth, `opcache-overrides.ini`, `php-overrides.ini`, `scripts/check-comment-smell.php` and `tests/bootstrap.php`.
- `Previon\LaravelBase\Testing\TestDatabaseName` gives every git worktree its own test database, `testing_<folder>`, overridable with `TEST_DB_DATABASE`.
