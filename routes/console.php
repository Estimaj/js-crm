<?php

use App\Models\ActivityEntry;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Deletes Activity entries older than 30 days. The host runs the scheduler from cron (docs/deployment.md).
Schedule::command('model:prune', ['--model' => [ActivityEntry::class]])->daily();
