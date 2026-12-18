#!/bin/sh
# Valkey restarts with every deploy, at the same time as the workers. phpredis gives up within a few seconds,
# which suits a web request but kills a worker, so the worker waits here for Valkey to answer. When Valkey
# has not come within the wait, the worker starts anyway and fails with its own error, as without this script.
php -r '
$host = getenv("REDIS_HOST") ?: "valkey";
$port = (int) (getenv("REDIS_PORT") ?: 6379);
$seconds = getenv("VALKEY_WAIT_SECONDS");
$deadline = time() + ($seconds === false ? 60 : (int) $seconds);

do {
    $connection = @fsockopen($host, $port, $errorCode, $errorMessage, 1);

    if ($connection !== false) {
        stream_set_timeout($connection, 1);
        fwrite($connection, "PING\r\n");
        $reply = fgets($connection);
        fclose($connection);

        // Any reply but LOADING means Valkey takes commands, an authentication error included.
        if ($reply !== false && ! str_starts_with($reply, "-LOADING")) {
            exit(0);
        }
    }

    sleep(1);
} while (time() < $deadline);

fwrite(STDERR, "Valkey at {$host}:{$port} did not answer within the wait, starting the worker anyway.\n");
'

exec "$@"
