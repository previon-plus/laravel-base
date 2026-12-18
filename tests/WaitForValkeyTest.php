<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/**
 * Starts the worker command through the shared wait script, the way the horizon and scheduler images do.
 */
function startThroughWaitScript(int $port, int $waitSeconds): Process
{
    $process = new Process(
        ['/bin/sh', dirname(__DIR__).'/templates/lagoon/wait-for-valkey.sh', PHP_BINARY, '-r', 'echo "worker started";'],
        env: ['REDIS_HOST' => '127.0.0.1', 'REDIS_PORT' => (string) $port, 'VALKEY_WAIT_SECONDS' => (string) $waitSeconds],
    );
    $process->start();

    return $process;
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

    $process = startThroughWaitScript($port, 30);
    answerPing($server, "+PONG\r\n");
    $process->wait();

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and($process->getOutput())->toBe('worker started')
        ->and(microtime(true) - $started)->toBeLessThan(10);
});

it('keeps waiting while valkey is still loading its data', function (): void {
    [$server, $port] = fakeValkey();

    $process = startThroughWaitScript($port, 30);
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

    $process = startThroughWaitScript($port, 2);
    $process->wait();

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and($process->getOutput())->toBe('worker started')
        ->and($process->getErrorOutput())->toContain('127.0.0.1:'.$port)
        ->and(microtime(true) - $started)->toBeGreaterThanOrEqual(2);
});
