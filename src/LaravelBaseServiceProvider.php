<?php

declare(strict_types=1);

namespace Previon\LaravelBase;

use Illuminate\Support\ServiceProvider;
use Previon\LaravelBase\Console\BaseCommand;

class LaravelBaseServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([BaseCommand::class]);
        }
    }
}
