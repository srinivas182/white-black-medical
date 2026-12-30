<?php

declare(strict_types=1);

namespace App\Launch;

use App\Activity\ActivityLog;
use App\Apps\AppRules;
use App\Booking\BookingWatch;
use App\Connections\HqConnection;
use App\Country\Country;
use App\Country\CountryKit;
use App\CountryCell\DataPlaces;
use App\Identity\HqMember;
use App\Protection\Drill;
use App\Protection\ProtectionReport;
use App\Protection\ServerCheck;
use App\Safety\NoticeReport;
use App\SafetyReview\ReviewDesk;
use App\Support\HelpRequest;
use App\Watch\Alarm;
use App\Watch\DutyWeek;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What must be true before real people are in the system. The platform checks what it can, a person confirms the rest. */
final readonly class LaunchList
{
    public function __construct(private LaunchRules $rules, private ActivityLog $log, private ServerCheck $server, private ProtectionReport $protection, private AppRules $apps, private BookingWatch $bookings, private ReviewDesk $reviews) {}

    /**
     * @param  array{pilot: ?Carbon, web: ?Carbon}  $since  Since when these doors are open
     * @return list<array{key: string, door: string, auto: bool, title: string, note: string, done: bool, by: ?string}>
     */
    public function all(Request $request, array $since): array
    {
        $ticks = DB::table('launch_checks')->get()->keyBy('key');

        return array_map(function (array $c) use ($ticks, $request, $since): array {
            if ($c['auto']) {
                return [...$c, 'done' => $this->isTrue($c['key'], $request, $since), 'by' => null];
            }

            $tick = $ticks->get($c['key']);

            return [...$c, 'note' => $tick === null ? $c['note'] : (string) $tick->note, 'done' => $tick !== null, 'by' => $tick === null ? null : $tick->done_by.', '.Carbon::parse($tick->done_at)->setTimezone(Country::zone())->format('j M Y')];
        }, $this->rules->checks);
    }

    public function mark(string $key, bool $done, string $note, HqMember $by): void
    {
        $this->rules->byHand($key);
        DB::table('launch_checks')->where('key', $key)->delete();
        $done && DB::table('launch_checks')->insert(['key' => $key, 'note' => $note, 'done_by' => $by->name, 'done_at' => now()]);
        $this->log->hq($by, $done ? 'launch.ticked' : 'launch.taken_back', ['check' => $key]);
    }

    /** @param  array{pilot: ?Carbon, web: ?Carbon}  $since */
    private function isTrue(string $key, Request $request, array $since): bool
    {
        $contact = $this->apps->contact();
        $works = fn (string $kind): bool => HqConnection::query()->where(['kind' => $kind, 'active' => true, 'test_ok' => true])->where('service', '<>', 'test')->exists();

        $long = fn (?Carbon $at, int $days): bool => $at !== null && $at->lte(now()->subDays($days));

        return match ($key) {
            'sms', 'whatsapp' => $works($key),
            // The key service is connected together with the hosting. Until then the platform refuses to run in production.
            'vault' => false,
            'country' => app(CountryKit::class)->isChecked(Country::here()->code),
            'places' => app(DataPlaces::class)->known(Country::here()->code),
            'backup' => NoticeReport::backupIsFresh() && NoticeReport::restoreIsProven(),
            'server' => ! in_array(false, array_column($this->server->rows($request), 'ok'), true),
            'outside' => Drill::query()->where('kind', 'outside')->where('day', '>', now()->subYear()->toDateString())->orderByDesc('day')->orderByDesc('created_at')->first()?->ok === true,
            'oncall' => ! in_array(null, DutyWeek::people(), true) && Alarm::query()->where('kind', 'test')->whereNotNull('taken_at')->where('created_at', '>', now()->subDays(30))->exists(),
            'review' => $this->reviews->isReviewed(),
            'serious' => ! $this->reviews->hasSerious(),
            'breach' => ! $this->protection->hasOpenBreach(),
            'contact' => $contact['email'] !== '' && $contact['phone'] !== '',
            // Days before the first centre is open are quiet too, but they say nothing.
            'quiet' => $long($since['pilot'], $this->rules->quietDays) && $this->bookings->failures($this->rules->quietDays) === 0 && ! HelpRequest::query()->where(['stage' => 'open', 'urgent' => true])->exists(),
            'days' => $long($since['web'], $this->rules->appsAfterDays),
            'links' => $this->apps->areLinked(['patient', 'care']),
            default => false,
        };
    }
}
