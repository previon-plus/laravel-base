<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    $this->project = sys_get_temp_dir().'/previon-bootstrap-'.uniqid();
    File::ensureDirectoryExists($this->project.'/tests');
    File::ensureDirectoryExists($this->project.'/vendor');
    File::copy(dirname(__DIR__).'/templates/tests/bootstrap.php', $this->project.'/tests/bootstrap.php');
    file_put_contents($this->project.'/vendor/autoload.php', '<?php require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).';');
});

afterEach(function (): void {
    File::deleteDirectory($this->project);
});

/**
 * Runs the bootstrap the way PHPUnit does, with the values phpunit.xml forces in $_ENV, and returns the database it leaves.
 *
 * @param  array<string, string>  $forced
 */
function databaseAfterBootstrap(string $project, array $forced): Process
{
    $code = sprintf(
        '$_ENV = %s; require %s; echo $_ENV["DB_DATABASE"];',
        var_export($forced, true),
        var_export($project.'/tests/bootstrap.php', true),
    );

    $process = new Process([PHP_BINARY, '-r', $code], $project, ['DB_HOST' => false, 'TEST_DB_DATABASE' => false]);
    $process->run();

    return $process;
}

it('still sets the test database when the database server is unreachable', function (): void {
    $process = databaseAfterBootstrap($this->project, [
        'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => 'testing',
        'DB_HOST' => 'unreachable.invalid',
        'DB_USERNAME' => 'lagoon',
        'DB_PASSWORD' => 'lagoon',
    ]);

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and($process->getOutput())->toBe('testing');
});

it('leaves an in-memory sqlite test database alone', function (): void {
    $process = databaseAfterBootstrap($this->project, ['DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:']);

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and($process->getOutput())->toBe(':memory:');
});
