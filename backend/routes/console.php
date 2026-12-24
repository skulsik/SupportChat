<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('app:process-outbox-events --limit=100')
    ->everySecond()
    ->withoutOverlapping(2)
    ->onOneServer()
    ->appendOutputTo(storage_path('logs/outbox-processor.log'));
