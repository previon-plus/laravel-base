<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

beforeEach(function (): void {
    $this->project = sys_get_temp_dir().'/previon-worker-'.uniqid();
    File::makeDirectory($this->project);
});

afterEach(function (): void {
    File::deleteDirectory($this->project);
});

/**
 * Starts the worker command through the shared wait script from the project root, the way the horizon and scheduler
 * images do.
 *
 * @param  array<string, string|false>  $env
 */
function startThroughWaitScript(string $project, array $env, int $waitSeconds): Process
{
    $process = new Process(
        ['/bin/sh', dirname(__DIR__).'/templates/lagoon/wait-for-valkey.sh', PHP_BINARY, '-r', 'echo "worker started";'],
        $project,
        [...$env, 'VALKEY_WAIT_SECONDS' => (string) $waitSeconds],
    );
    $process->start();

    return $process;
}

/**
 * A Laravel project whose Redis connection defaults to the valkey service, like the projects' config/database.php.
 */
function makeLaravelProject(string $project, string $dotenv = ''): void
{
    File::ensureDirectoryExists($project.'/vendor');
    File::ensureDirectoryExists($project.'/bootstrap/cache');
    File::ensureDirectoryExists($project.'/config');
    file_put_contents($project.'/vendor/autoload.php', '<?php return require '.var_export(dirname(__DIR__).'/vendor/autoload.php', true).';');
    file_put_contents($project.'/bootstrap/app.php', '<?php return Illuminate\Foundation\Application::configure(basePath: dirname(__DIR__))->create();');
    file_put_contents($project.'/config/database.php', <<<'PHP'
        <?php return ['redis' => ['default' => ['host' => env('REDIS_HOST', 'valkey'), 'port' => env('REDIS_PORT', '6379')]]];
        PHP);
    file_put_contents($project.'/.env', $dotenv);
}

/**
 * Listens on a free local port, where the tests answer for Valkey themselves.
 *
 * @return array{resource, int}
 */
function fakeValkey(): array
{
    $server = stream_socket_server('tcp://127.0.0.1:0');

    return [$server, (int) substr(strrchr(stream_socket_get_name($server, false), ':'), 1)];
}

/**
 * Accepts one connection on the fake Valkey and answers its PING.
 *
 * @param  resource  $server
 */
function answerPing($server, string $reply): void
{
    $connection = stream_socket_accept($server, 10);
    expect(fgets($connection))->toStartWith('PING');
    fwrite($connection, $reply);
    fclose($connection);
}

it('starts the worker once valkey answers', function (): void {
    [$server, $port] = fakeValkey();
    $started = microtime(true);

    $process = startThroughWaitScript($this->project, ['REDIS_HOST' => '127.0.0.1', 'REDIS_PORT' => (string) $port], 30);
    answerPing($server, "+PONG\r\n");
    $process->wait();

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and($process->getOutput())->toBe('worker started')
        ->and(microtime(true) - $started)->toBeLessThan(10);
});

it('keeps waiting while valkey is still loading its data', function (): void {
    [$server, $port] = fakeValkey();

    $process = startThroughWaitScript($this->project, ['REDIS_HOST' => '127.0.0.1', 'REDIS_PORT' => (string) $port], 30);
    answerPing($server, "-LOADING Valkey is loading the dataset in memory\r\n");
    expect($process->isRunning())->toBeTrue();
    answerPing($server, "+PONG\r\n");
    $process->wait();

    expect($process->getOutput())->toBe('worker started');
});

it('starts the worker anyway once valkey has not come within the wait', function (): void {
    [$server, $port] = fakeValkey();
    fclose($server);
    $started = microtime(true);

    $process = startThroughWaitScript($this->project, ['REDIS_HOST' => '127.0.0.1', 'REDIS_PORT' => (string) $port], 2);
    $process->wait();

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and($process->getOutput())->toBe('worker started')
        ->and($process->getErrorOutput())->toContain('127.0.0.1:'.$port)
        ->and(microtime(true) - $started)->toBeGreaterThanOrEqual(2);
});

it('waits for the redis host the project sets only in its dotenv file', function (): void {
    [$server, $port] = fakeValkey();
    makeLaravelProject($this->project, "REDIS_HOST=127.0.0.1\nREDIS_PORT={$port}\n");

    $process = startThroughWaitScript($this->project, ['REDIS_HOST' => false, 'REDIS_PORT' => false], 30);
    answerPing($server, "+PONG\r\n");
    $process->wait();

    expect($process->getOutput())->toBe('worker started')
        ->and($process->getErrorOutput())->not->toContain('Laravel could not tell');
});

it('waits for the valkey service when the project sets no redis host', function (): void {
    makeLaravelProject($this->project);

    $process = startThroughWaitScript($this->project, ['REDIS_HOST' => false, 'REDIS_PORT' => false], 1);
    $process->wait();

    expect($process->getOutput())->toBe('worker started')
        ->and($process->getErrorOutput())->toContain('valkey:6379');
});

it('falls back to REDIS_HOST when laravel cannot boot', function (): void {
    [$server, $port] = fakeValkey();
    makeLaravelProject($this->project);
    file_put_contents($this->project.'/bootstrap/app.php', '<?php throw new RuntimeException("broken");');

    $process = startThroughWaitScript($this->project, ['REDIS_HOST' => '127.0.0.1', 'REDIS_PORT' => (string) $port], 30);
    answerPing($server, "+PONG\r\n");
    $process->wait();

    expect($process->getOutput())->toBe('worker started')
        ->and($process->getErrorOutput())->toContain('Laravel could not tell');
});
