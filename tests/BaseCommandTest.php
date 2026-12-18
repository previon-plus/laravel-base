<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

beforeEach(function (): void {
    $this->project = sys_get_temp_dir().'/previon-base-'.uniqid();
    File::makeDirectory($this->project);
    $this->app->setBasePath($this->project);
});

afterEach(function (): void {
    File::deleteDirectory($this->project);
});

it('writes every shared file into the project', function (): void {
    $this->artisan('previon:base')->assertSuccessful();

    foreach (['lagoon/nginx-laravel.conf', 'lagoon/01-entry-point-setup-laravel.sh', 'scripts/check-comment-smell.php', 'tests/bootstrap.php'] as $file) {
        expect(file_get_contents($this->project.'/'.$file))->toBe(file_get_contents(dirname(__DIR__).'/templates/'.$file));
    }
});

it('writes the commit hooks and their rules', function (): void {
    $this->artisan('previon:base')->assertSuccessful();

    foreach (['.husky/pre-commit', '.husky/commit-msg', 'commitlint.config.js'] as $file) {
        expect(file_get_contents($this->project.'/'.$file))->toBe(file_get_contents(dirname(__DIR__).'/templates/'.$file));
    }
});

it('writes the editor and formatter settings', function (): void {
    $this->artisan('previon:base')->assertSuccessful();

    foreach (['.editorconfig', '.prettierrc', '.gitattributes', '.npmrc'] as $file) {
        expect(file_get_contents($this->project.'/'.$file))->toBe(file_get_contents(dirname(__DIR__).'/templates/'.$file));
    }
});

it('writes a missing hook executable like the projects track it', function (): void {
    $this->artisan('previon:base')->assertSuccessful();

    expect(fileperms($this->project.'/.husky/pre-commit') & 0777)->toBe(0755)
        ->and(fileperms($this->project.'/.husky/commit-msg') & 0777)->toBe(0755);
});

it('leaves an executable hook executable when it rewrites it', function (): void {
    File::ensureDirectoryExists($this->project.'/.husky');
    file_put_contents($this->project.'/.husky/pre-commit', "npx lint-staged\n");
    chmod($this->project.'/.husky/pre-commit', 0755);

    $this->artisan('previon:base')->assertSuccessful();

    expect(file_get_contents($this->project.'/.husky/pre-commit'))->toBe(file_get_contents(dirname(__DIR__).'/templates/.husky/pre-commit'))
        ->and(is_executable($this->project.'/.husky/pre-commit'))->toBeTrue();
});

it('names only the files it changed when writing', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    file_put_contents($this->project.'/lagoon/nginx-laravel.conf', "# changed by hand\n", FILE_APPEND);

    $this->artisan('previon:base')
        ->expectsOutputToContain('lagoon/nginx-laravel.conf')
        ->doesntExpectOutputToContain('lagoon/php-overrides.ini')
        ->assertSuccessful();
});

it('lists what it cannot fix itself after writing', function (): void {
    writeCompose($this->project, '');
    rename($this->project.'/compose.yml', $this->project.'/docker-compose.yml');

    $this->artisan('previon:base')
        ->expectsOutputToContain('Rename docker-compose.yml to compose.yml')
        ->assertFailed();
});

it('passes the check while the project holds the shared files unchanged', function (): void {
    $this->artisan('previon:base')->assertSuccessful();

    $this->artisan('previon:base', ['--check' => true])->assertSuccessful();
});

it('fails the check and names every file that drifted or is missing', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    file_put_contents($this->project.'/lagoon/nginx-laravel.conf', "# changed by hand\n", FILE_APPEND);
    unlink($this->project.'/scripts/check-comment-smell.php');

    $this->artisan('previon:base', ['--check' => true])
        ->expectsOutputToContain('lagoon/nginx-laravel.conf')
        ->expectsOutputToContain('scripts/check-comment-smell.php')
        ->assertFailed();
});

it('leaves the project alone while checking', function (): void {
    $this->artisan('previon:base', ['--check' => true])->assertFailed();

    expect(File::allFiles($this->project))->toBeEmpty();
});

function excludeInComposer(string $project, array $files): void
{
    file_put_contents($project.'/composer.json', json_encode([
        'name' => 'example/project',
        'extra' => ['previon-base' => ['except' => $files]],
    ]));
}

it('passes the check without the files the project excludes in composer.json', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    unlink($this->project.'/tests/bootstrap.php');
    excludeInComposer($this->project, ['tests/bootstrap.php']);

    $this->artisan('previon:base', ['--check' => true])->assertSuccessful();
});

it('keeps a file the project excludes when writing the shared files', function (): void {
    File::ensureDirectoryExists($this->project.'/lagoon');
    file_put_contents($this->project.'/lagoon/php-overrides.ini', "; own limits\n");
    excludeInComposer($this->project, ['lagoon/php-overrides.ini']);

    $this->artisan('previon:base')->assertSuccessful();

    expect(file_get_contents($this->project.'/lagoon/php-overrides.ini'))->toBe("; own limits\n");
});

it('fails the check when composer.json excludes a file the package does not ship', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    excludeInComposer($this->project, ['lagoon/php-override.ini']);

    $this->artisan('previon:base', ['--check' => true])
        ->expectsOutputToContain('lagoon/php-override.ini')
        ->assertFailed();
});

function writeDockerfile(string $project, array $copied): void
{
    $lines = array_map(fn (string $file): string => "COPY {$file} /somewhere/".basename($file), $copied);
    File::ensureDirectoryExists($project.'/lagoon');

    file_put_contents($project.'/lagoon/php.dockerfile', "FROM uselagoon/php-8.5-fpm\n".implode("\n", $lines)."\n");
}

it('fails the check for a shared lagoon file no dockerfile copies into an image', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    writeDockerfile($this->project, ['lagoon/01-entry-point-setup-laravel.sh', 'lagoon/nginx-laravel.conf', 'lagoon/opcache-overrides.ini']);

    $this->artisan('previon:base', ['--check' => true])
        ->expectsOutputToContain('lagoon/php-overrides.ini')
        ->assertFailed();
});

it('passes the check when the dockerfiles copy every shared lagoon file', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    writeWebImages($this->project);

    $this->artisan('previon:base', ['--check' => true])->assertSuccessful();
});

function writeWebImages(string $project): void
{
    writeDockerfile($project, ['lagoon/01-entry-point-setup-laravel.sh', 'lagoon/nginx-laravel.conf', 'lagoon/opcache-overrides.ini', 'lagoon/php-overrides.ini']);
}

function writeCompose(string $project, string $environment, array $workers = []): void
{
    $workerServices = implode('', array_map(fn (string $worker): string => <<<YAML
            {$worker}:
                environment:
                    <<: *default-environment

        YAML, $workers));

    file_put_contents($project.'/compose.yml', <<<YAML
        x-environment:
            &default-environment
            LAGOON_PROJECT: example
        {$environment}
        services:
            cli:
                environment:
                    <<: *default-environment
            php:
                environment:
                    <<: *default-environment
            nginx:
                environment:
                    <<: *default-environment
        {$workerServices}
        YAML);
}

it('passes the check when compose revalidates every php file locally', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    writeCompose($this->project, '    PHP_OPCACHE_REVALIDATE_FREQ: 0');

    $this->artisan('previon:base', ['--check' => true])->assertSuccessful();
});

it('fails the check while the compose file still has the old docker-compose.yml name', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    writeCompose($this->project, '    PHP_OPCACHE_REVALIDATE_FREQ: 0');
    rename($this->project.'/compose.yml', $this->project.'/docker-compose.yml');

    $this->artisan('previon:base', ['--check' => true])
        ->expectsOutputToContain('Rename docker-compose.yml to compose.yml')
        ->assertFailed();
});

it('fails the check while compose leaves php to cache files for seconds locally', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    writeCompose($this->project, '');

    $this->artisan('previon:base', ['--check' => true])
        ->expectsOutputToContain('compose.yml: set PHP_OPCACHE_REVALIDATE_FREQ: 0')
        ->assertFailed();
});

it('writes the worker images and their wait for valkey for a project with workers', function (): void {
    writeCompose($this->project, '    PHP_OPCACHE_REVALIDATE_FREQ: 0', ['horizon', 'scheduler']);
    writeWebImages($this->project);

    $this->artisan('previon:base')->assertSuccessful();

    foreach (['lagoon/horizon.dockerfile', 'lagoon/scheduler.dockerfile', 'lagoon/worker-php.ini', 'lagoon/wait-for-valkey.sh'] as $file) {
        expect(file_get_contents($this->project.'/'.$file))->toBe(file_get_contents(dirname(__DIR__).'/templates/'.$file));
    }
});

it('writes only the image of the worker the project runs', function (): void {
    writeCompose($this->project, '    PHP_OPCACHE_REVALIDATE_FREQ: 0', ['horizon']);
    writeWebImages($this->project);

    $this->artisan('previon:base')->assertSuccessful();

    expect($this->project.'/lagoon/horizon.dockerfile')->toBeFile()
        ->and($this->project.'/lagoon/scheduler.dockerfile')->not->toBeFile();
});

it('leaves the worker files out of a project without workers', function (): void {
    writeCompose($this->project, '    PHP_OPCACHE_REVALIDATE_FREQ: 0');

    $this->artisan('previon:base')->assertSuccessful();

    foreach (['lagoon/horizon.dockerfile', 'lagoon/scheduler.dockerfile', 'lagoon/worker-php.ini', 'lagoon/wait-for-valkey.sh'] as $file) {
        expect($this->project.'/'.$file)->not->toBeFile();
    }
    $this->artisan('previon:base', ['--check' => true])->assertSuccessful();
});

it('fails the check for a worker image that drifted', function (): void {
    writeCompose($this->project, '    PHP_OPCACHE_REVALIDATE_FREQ: 0', ['horizon', 'scheduler']);
    writeWebImages($this->project);
    $this->artisan('previon:base')->assertSuccessful();
    file_put_contents($this->project.'/lagoon/horizon.dockerfile', "CMD [\"php\", \"artisan\", \"horizon\"]\n");

    $this->artisan('previon:base', ['--check' => true])
        ->expectsOutputToContain('lagoon/horizon.dockerfile')
        ->assertFailed();
});

it('passes the check when the shared worker images copy their php.ini', function (): void {
    writeCompose($this->project, '    PHP_OPCACHE_REVALIDATE_FREQ: 0', ['horizon', 'scheduler']);
    writeWebImages($this->project);

    $this->artisan('previon:base')->assertSuccessful();
    $this->artisan('previon:base', ['--check' => true])->assertSuccessful();
});

function writePackageJson(string $project, array $devDependencies): void
{
    file_put_contents($project.'/package.json', json_encode(['private' => true, 'devDependencies' => $devDependencies]));
}

it('fails the check while package.json lacks the commitlint packages the commit-msg hook runs', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    writePackageJson($this->project, ['husky' => '^9.1.7', '@commitlint/cli' => '^21.2.3']);

    $this->artisan('previon:base', ['--check' => true])
        ->expectsOutputToContain('@commitlint/config-conventional')
        ->assertFailed();
});

it('passes the check when package.json has the commitlint packages', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    writePackageJson($this->project, ['husky' => '^9.1.7', '@commitlint/cli' => '^21.2.3', '@commitlint/config-conventional' => '^21.2.3']);

    $this->artisan('previon:base', ['--check' => true])->assertSuccessful();
});

it('leaves the commitlint packages to a project that keeps its own commit-msg hook', function (): void {
    $this->artisan('previon:base')->assertSuccessful();
    excludeInComposer($this->project, ['.husky/commit-msg']);
    writePackageJson($this->project, ['husky' => '^9.1.7']);

    $this->artisan('previon:base', ['--check' => true])->assertSuccessful();
});

function requirePhp(string $project, string $constraint): void
{
    file_put_contents($project.'/composer.json', json_encode(['name' => 'example/project', 'require' => ['php' => $constraint]]));
}

function pintRules(string $project): array
{
    return json_decode(file_get_contents($project.'/pint.json'), true)['rules'];
}

it('keeps the parentheses after new in pint.json for a project that still allows php below 8.4', function (string $constraint): void {
    requirePhp($this->project, $constraint);

    $this->artisan('previon:base')->assertSuccessful();

    expect(pintRules($this->project))->toHaveKey('declare_strict_types')
        ->not->toHaveKey('new_expression_parentheses');
})->with(['^8.3', '^8.2|^8.3|^8.4', '>=8.3 <9.0']);

it('drops the parentheses after new in pint.json for a project on php 8.4 or later', function (string $constraint): void {
    requirePhp($this->project, $constraint);

    $this->artisan('previon:base')->assertSuccessful();

    expect(pintRules($this->project))->toHaveKey('new_expression_parentheses');
})->with(['^8.4', '^8.5', '~8.5.0']);

it('keeps the parentheses after new in pint.json for a project with no php constraint', function (): void {
    $this->artisan('previon:base')->assertSuccessful();

    expect(pintRules($this->project))->not->toHaveKey('new_expression_parentheses');
});

it('fails the check for a project on php 8.3 whose pint.json drops the parentheses after new', function (): void {
    requirePhp($this->project, '^8.5');
    $this->artisan('previon:base')->assertSuccessful();
    requirePhp($this->project, '^8.3');

    $this->artisan('previon:base', ['--check' => true])
        ->expectsOutputToContain('pint.json')
        ->assertFailed();
});
