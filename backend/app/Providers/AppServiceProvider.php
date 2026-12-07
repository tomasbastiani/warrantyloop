<?php

namespace App\Providers;

use App\Support\BrandContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(BrandContext::class, fn () => new BrandContext());
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction() && $this->app->runningUnitTests());
    }
}
