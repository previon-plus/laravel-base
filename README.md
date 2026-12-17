# previon/laravel-base

The setup Previon's Laravel projects on Lagoon share, kept in one place instead of being copied from project to project.

Requires PHP 8.3 and Laravel 12 or 13.

```sh
composer require --dev previon/laravel-base
php artisan previon:base           # write the shared files that differ, then list what is left to do by hand
php artisan previon:base --check   # list the files that differ and what is left to do by hand, change nothing
```

Both exit 1 while anything is left. `--check` belongs in every project's pipeline: a file changed by hand turns the pipeline red instead of drifting unnoticed. A change to a shared file goes into this package and reaches the projects through `composer update` and `previon:base`. What a project needs beyond the shared files (Horizon, ClamAV, a redirect map) stays in files of its own next to them.

What `previon:base` cannot write, because the file belongs to the project, it lists instead:

- a shared file in `lagoon/` that no `lagoon/*.dockerfile` copies into an image,
- a `docker-compose.yml`, which is to be renamed `compose.yml`,
- a `compose.yml` without `PHP_OPCACHE_REVALIDATE_FREQ: 0` (see below),
- an exclusion in `composer.json` that names a file the package does not ship.

## Leaving a file out

A project that keeps its own version of a shared file names it in `composer.json`. `previon:base` then neither writes nor checks it:

```json
"extra": {
    "previon-base": {
        "except": ["tests/bootstrap.php"]
    }
}
```

## Upload limits

`php-overrides.ini` and `nginx-laravel.conf` allow ten files of 20 MB and 210 MB per request. A project that needs more sets these variables in its Lagoon environment and its `compose.yml`, and keeps the shared files:

| Variable | Default |
|----------|---------|
| `PHP_UPLOAD_MAX_FILESIZE` | `20M` |
| `PHP_MAX_FILE_UPLOADS` | `10` |
| `PHP_POST_MAX_SIZE` | `210M` |
| `NGINX_CLIENT_MAX_BODY_SIZE` | `210m` |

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
| `lagoon/php-overrides.ini` | Keeps arguments, and with them personal data, out of stack traces in logs and Sentry, and holds the upload limits nginx allows. |
| `scripts/check-comment-smell.php` | The pre-commit check for comments that restate the code. Lets a docblock with prose and `@param` tags and stacked PHP attributes through. |
| `tests/bootstrap.php` | Mirrors the forced test values into `$_SERVER`. On MySQL and MariaDB it resolves the test database per worktree through `TestDatabaseName` and creates it when missing; SQLite stays untouched. |
| `.husky/pre-commit` | Runs lint-staged and the comment check on the staged PHP files. Written as 755, like the projects track their hooks. |
| `.husky/commit-msg` | Checks the commit message against `commitlint.config.js`. Written as 755. |
| `commitlint.config.js` | The commit message rules: conventional type, scope format, lowercase subject, no dashes as punctuation, no body beyond a breaking change or issue footer. |
| `pint.json` | Laravel's preset with strict types and no parentheses around `new` expressions without arguments. |
| `.editorconfig`, `.prettierrc` | Indentation, line endings and the Blade and Tailwind formatting. |
| `.gitattributes` | LF line endings and the diff drivers per file type. |
| `.npmrc` | Runs no install scripts of npm packages and audits on install. |

`--check` also expects `PHP_OPCACHE_REVALIDATE_FREQ: 0` in the environment block of `compose.yml` that the cli and php services share. `opcache-overrides.ini` reads it, so an edited file takes effect on the next request locally, while Lagoon, which never reads compose, keeps PHP's 2 seconds.

## Development

```sh
docker run --rm -v $PWD:/pkg -w /pkg uselagoon/php-8.5-cli composer install
docker run --rm -v $PWD:/pkg -w /pkg uselagoon/php-8.5-cli vendor/bin/pest
```
