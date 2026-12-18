#!/bin/sh
# Valkey restarts with every deploy, at the same time as the workers. phpredis gives up within a few seconds,
# which suits a web request but kills a worker, so the worker waits here for Valkey to answer. When Valkey
# has not come within the wait, the worker starts anyway and fails with its own error, as without this script.

# Laravel reads the host from .env files this shell never sees, so it is asked for the connection Horizon uses.
redis=$(php -r '
ob_start();
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$connection = config("database.redis.".config("horizon.use", "default"));
ob_end_clean();
$url = parse_url((string) ($connection["url"] ?? "")) ?: [];
$host = $url["host"] ?? $connection["host"] ?? "";
if ($host === "") {
    exit(1);
}
echo $host, " ", $url["port"] ?? $connection["port"] ?? 6379;
' 2>/dev/null) || {
    echo "Laravel could not tell the Redis connection, waiting for REDIS_HOST and REDIS_PORT instead." >&2
    redis="${REDIS_HOST:-valkey} ${REDIS_PORT:-6379}"
}

REDIS_HOST="${redis% *}" REDIS_PORT="${redis##* }" php -r '
$host = getenv("REDIS_HOST");
$port = (int) getenv("REDIS_PORT");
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
