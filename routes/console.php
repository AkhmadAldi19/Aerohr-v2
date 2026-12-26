<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console & Scheduled Automation Routes (Shared-Hosting Compatible)
|--------------------------------------------------------------------------
| On shared hosting (cPanel/Rumahweb), configure a single cron job:
|   * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
| Or invoke directly once daily:
|   0 7 * * * php /path/to/artisan aerohr:contracts:process-reminders
*/

Schedule::command('aerohr:contracts:process-reminders')
    ->dailyAt('07:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping(30);
