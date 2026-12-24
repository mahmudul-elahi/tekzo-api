<?php

use App\Models\Customer\CustomerRefreshToken;
use App\Models\Order\OrderAttempt;
use App\Models\Product\Product;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('disposable:update')->daily();
Schedule::command('app:clear-stale-chunk-uploads')->hourly();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('model:prune', ['--model' => [OrderAttempt::class, CustomerRefreshToken::class]])->daily();
Schedule::command('app:report-refunded-orders')->hourly()->withoutOverlapping();

// Products are saved in the POS: new ones are found within a minute, renamed categories and brands within 30
Schedule::command('app:index-changed-products')->everyMinute()->withoutOverlapping(5);
Schedule::command('scout:import', [Product::class])->everyThirtyMinutes()->withoutOverlapping();
