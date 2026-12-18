ARG CLI_IMAGE
FROM ${CLI_IMAGE:-cli}

COPY lagoon/worker-php.ini /usr/local/etc/php/php.ini

# Valkey restarts with every deploy, so the scheduler starts only once it answers.
CMD ["/bin/sh", "/app/lagoon/wait-for-valkey.sh", "/usr/local/bin/php", "artisan", "schedule:work"]
