<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        if (request()->header('X-Forwarded-Proto') === 'https') {
            URL::forceScheme('https');
        }

        View::composer('partials.add-dialog', function ($view): void {
            $view->with('products', DB::table('products')->orderBy('id')->get(['id', 'name']));
            $view->with('markets', DB::table('listings')->distinct()->orderBy('marketplace')->pluck('marketplace'));
        });
    }
}
