<?php

namespace Sabuj073\EcommerceImageSearch;

use Illuminate\Support\ServiceProvider;

class EcommerceImageSearchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/ecommerce-image-search.php', 'ecommerce-image-search');

        $this->app->singleton(OpenAIImageSearch::class, function ($app) {
            return new OpenAIImageSearch(config('ecommerce-image-search'));
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/ecommerce-image-search.php' => config_path('ecommerce-image-search.php'),
            ], 'ecommerce-image-search-config');
        }
    }
}
