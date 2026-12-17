<?php

declare(strict_types=1);

namespace Previon\LaravelBase\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Previon\LaravelBase\LaravelBaseServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [LaravelBaseServiceProvider::class];
    }
}
