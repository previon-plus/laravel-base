# previon/laravel-base

The setup Previon's Laravel projects on Lagoon share, kept in one place instead of being copied from project to project.

```sh
composer require --dev previon/laravel-base
php artisan previon:base           # write the shared files into the project
php artisan previon:base --check   # list the ones that differ, change nothing
```

`--check` belongs in every project's pipeline: a file changed by hand turns the pipeline red instead of drifting unnoticed. A change to a shared file goes into this package and reaches the projects through `composer update` and `previon:base`. What a project needs beyond the shared files (Horizon, ClamAV, a redirect map) stays in files of its own next to them.

## Contents

Code, used from `vendor/`:

| Class | Purpose |
|-------|---------|
| `Previon\LaravelBase\Testing\TestDatabaseName` | Picks the test database: `testing` in the main checkout, `testing_<folder>` in a git worktree, so parallel sessions never share one. `TEST_DB_DATABASE` overrides it. |

Files `previon:base` writes, relative to the project root:

| File | What it does |
|------|--------------|
| `lagoon/01-entry-point-setup-laravel.sh` | Builds the config, route and event caches at container start in production, and keeps a generated `APP_KEY` out of the container log. |
| `lagoon/nginx-laravel.conf` | Limits the request size to 210 MB instead of the base image's 2 GB. `/health` and `/up` stay reachable for Oh Dear and Lagoon behind basic auth, and the location is harmless without it. |
| `lagoon/opcache-overrides.ini` | Revalidates every file on each request locally, through `PHP_OPCACHE_REVALIDATE_FREQ` from compose, so an edit shows without a restart. |
| `lagoon/php-overrides.ini` | Keeps arguments, and with them personal data, out of stack traces in logs and Sentry, and holds the request size nginx allows. |
| `scripts/check-comment-smell.php` | The pre-commit check for comments that restate the code. Lets a docblock with prose and `@param` tags and stacked PHP attributes through. |
| `tests/bootstrap.php` | Mirrors the forced test values into `$_SERVER` and resolves the test database per worktree through `TestDatabaseName`, creating it when missing. |

`--check` also expects `PHP_OPCACHE_REVALIDATE_FREQ: 0` in the environment block of `compose.yml` that the cli and php services share. `opcache-overrides.ini` reads it, so an edited file takes effect on the next request locally, while Lagoon, which never reads compose, keeps PHP's 2 seconds.

## Development

```sh
docker run --rm -v $PWD:/pkg -w /pkg uselagoon/php-8.5-cli composer install
docker run --rm -v $PWD:/pkg -w /pkg uselagoon/php-8.5-cli vendor/bin/pest
```
