<?php

namespace SquidWeb\CentralAi;

use Illuminate\Http\Client\Factory;
use Illuminate\Support\ServiceProvider;

class CentralAiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/central-ai.php', 'central-ai');

        $this->app->singleton(CentralAi::class, fn ($app) => new CentralAi(
            $app->make(Factory::class),
            (string) config('central-ai.url'),
            (string) config('central-ai.token'),
            (int) config('central-ai.timeout', 30),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/central-ai.php' => config_path('central-ai.php')], 'central-ai-config');
        }
    }
}
