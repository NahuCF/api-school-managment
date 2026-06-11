<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('charges:generate '.now()->format('Y-m'))->monthlyOn(1, '06:00');
Schedule::command('charges:apply-late-fees')->dailyAt('06:30');
Schedule::command('reminders:dispatch')->dailyAt('09:00');
