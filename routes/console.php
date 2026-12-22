<?php

use App\Models\AssistantConversation;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('assistant:snapshot-daily')
    ->dailyAt('00:05')
    ->timezone('Asia/Manila')
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('model:prune', ['--model' => [AssistantConversation::class]])
    ->dailyAt('00:20')
    ->timezone('Asia/Manila')
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('customers:clear-details')
    ->dailyAt('00:30')
    ->timezone('Asia/Manila')
    ->withoutOverlapping(10)
    ->onOneServer();
