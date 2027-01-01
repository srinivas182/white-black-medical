<?php

declare(strict_types=1);

use App\Country\Country;
use App\SecondSite\SiteGate;
use Illuminate\Support\Facades\Schedule;

Schedule::command('visits:remind')->hourly()->between('09:00', '18:00')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('stays:remind')->hourly()->between('09:00', '18:00')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('operations:remind')->hourly()->between('09:00', '18:00')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('home:ask')->hourly()->between('09:00', '18:00')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('online:remind')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('notes:clean')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
// A result that cannot wait and that nobody has confirmed.
Schedule::command('results:watch')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
// What has to be done for a patient today.
Schedule::command('follow:morning')->dailyAt('07:10')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
// Questions and claims on their way to the medical aids, and in the morning whoever comes in the next days.
Schedule::command('claims:carry')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('claims:carry --morning')->dailyAt('06:20')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('payments:watch')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('money:changes')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('invoices:make')->dailyAt('06:00')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('licences:remind')->dailyAt('09:00')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('invoices:remind')->dailyAt('09:30')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('orders:watch')->hourly()->between('08:00', '18:00')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('orders:move')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
// Is something broken? It also stops this list for nobody: a lock that is left over is gone after 5 minutes.
Schedule::command('watch:look')->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command('wards:calls')->everyMinute()->withoutOverlapping(5)->onOneServer();
Schedule::command('updates:watch')->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command('backup:make')->dailyAt('01:30')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('safety:watch')->dailyAt('08:30')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('machines:watch')->dailyAt('09:15')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('care:remind')->dailyAt('10:20')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('repeats:remind')->dailyAt('10:40')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('plans:remind')->dailyAt('10:50')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('reports:watch')->dailyAt('06:40')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
// Each hour: a hospital in another country has its midnight at another time.
Schedule::command('wards:nights')->hourlyAt(7)->withoutOverlapping()->onOneServer();
Schedule::command('finance:watch')->dailyAt('05:20')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('choices:count')->dailyAt('04:50')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('claims:measure')->dailyAt('05:12')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('teach:count')->dailyAt('05:05')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('wards:count')->dailyAt('04:30')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('hospital-app:measure')->dailyAt('04:40')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('results:measure')->dailyAt('04:50')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('cell:measure')->dailyAt('04:20')->timezone(Country::zone())->withoutOverlapping()->onOneServer();
Schedule::command('deliveries:forget')->dailyAt('03:40')->onOneServer();
Schedule::command('ways:forget')->dailyAt('03:50')->onOneServer();
Schedule::command('talks:forget')->dailyAt('04:00')->onOneServer();
Schedule::command('starts:watch')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('push:receipts')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
// Only on a test system: who came with a new program moves in by itself.
Schedule::command('demo:people --keep')->everyMinute()->when(fn (): bool => config()->boolean('platform.demo'))->withoutOverlapping(10)->onOneServer();
Schedule::command('accounts:erase')->hourly()->withoutOverlapping()->onOneServer();

// Of two sites only one does the regular work. This one line runs on both.
$both = Schedule::command('site:look')->everyMinute()->withoutOverlapping(5);

foreach (Schedule::events() as $event) {
    $event === $both || $event->skip(fn (): bool => ! app(SiteGate::class)->open());
}
