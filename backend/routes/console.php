<?php

use App\Core\Models\IdempotencyKey;
use App\Core\Scheduling\Jobs\ApplyScheduledChanges;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/* "Apply from" changes: new prices or settings that start at a set time. */
Schedule::job(new ApplyScheduledChanges)->everyMinute()->withoutOverlapping(10)->onOneServer();

/* Idempotency keys are kept a week (pos.idempotency.keep_hours), then pruned. */
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class]])->daily()->onOneServer();
