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

// Products saved outside this app reach the search index without the words ProductSearchVocabulary adds
Schedule::command('scout:import', [Product::class])->everyThirtyMinutes()->withoutOverlapping();
