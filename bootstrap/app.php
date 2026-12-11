<?php

use App\Http\Middleware\EnsureMlApiToken;
use App\Http\Middleware\EnsureUserHasArea;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\VerifyEsp32ApiKey;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'auth' => Authenticate::class,
            'role' => RoleMiddleware::class,
            'area' => EnsureUserHasArea::class,
            'ml.token' => EnsureMlApiToken::class,
            'esp32.auth' => VerifyEsp32ApiKey::class,
        ]);

        // Authorize by role before route-model binding resolves, so a
        // forbidden role (e.g. view-only SUPERVISOR) gets 403 on a write
        // URL regardless of whether the target record exists.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: RoleMiddleware::class,
        );
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Flips OPEN/IN_PROGRESS PM schedules to MISSED once their due_date
        // passes, even if nobody opens that PM's checklist — see
        // app/Console/Commands/MarkOverduePmSchedulesMissed.php. Needs the
        // server cron to actually call `php artisan schedule:run` every
        // minute, same as any Laravel scheduler.
        $schedule->command('pm-schedules:mark-overdue-missed')->dailyAt('00:05');

        // Same idea as the sweep above, for the Kedisiplinan PIC admin items
        // — see app/Console/Commands/MarkOverduePicDisciplineEntriesBreached.php.
        $schedule->command('pic-discipline:mark-overdue-breached')->dailyAt('00:10');

        // Daily check; database is created weekly and source code every two
        // weeks (config/backup.php), then copied to Google Drive when set up.
        $schedule->command('backup:scheduled')
            ->dailyAt(config('backup.schedule_time', '02:00'))
            ->timezone(config('app.timezone'))
            ->withoutOverlapping(120)
            ->when(fn () => (bool) config('backup.schedule_enabled'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
