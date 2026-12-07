<?php

namespace App\Providers;

use Google\Client as GoogleClient;
use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(GoogleClient::class, function (): GoogleClient {
            $client = new GoogleClient;
            $client->setHttpClient(new HttpClient(['connect_timeout' => 3, 'timeout' => 6]));

            return $client;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
