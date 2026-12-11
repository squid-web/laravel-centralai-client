<?php

namespace SquidWeb\CentralAi\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use SquidWeb\CentralAi\CentralAiServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [CentralAiServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('central-ai.url', 'https://ai.test/api/v1/');
        $app['config']->set('central-ai.token', 'cai_dev_test');
        $app['config']->set('central-ai.webhook_secret', 'whsec_test');
    }
}
