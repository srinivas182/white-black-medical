<?php

declare(strict_types=1);

namespace App\Packages;

use App\Access\RoleBook;
use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Identity\HqMember;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The package and add-ons of one centre.
 * An add-on opens at once. The rest of the first month is free, and a stopped one stays open until the month ends,
 * so nobody needs part-month sums.
 */
final readonly class Subscription
{
    public function __construct(private Overdue $overdue, private PriceBook $prices, private Modules $modules, private RoleBook $book, private ActivityLog $log, private CentreContext $context) {}

    public function buy(string $module, Centre $centre, StaffMember $by): void
    {
        $this->lock($centre);
        $this->prices->checkModule($module);

        if ($this->overdue->isClosed($centre)) {
            throw new Refusal('An invoice is late. Add-ons open again when it is paid.');
        }

        if (in_array($module, $this->prices->modulesOf($centre->package), true)) {
            throw new Refusal('Your package has this already.');
        }

        $stopping = $this->row($centre, $module);

        if ($stopping !== null && $stopping->until_day === null) {
            throw new Refusal('You have this already.');
        }

        // Stopped this month and wanted again: it simply goes on.
        $stopping !== null
            ? DB::table('centre_addons')->where('id', $stopping->id)->update(['until_day' => null, 'updated_at' => now()])
            : DB::table('centre_addons')->insert(['id' => (string) str()->uuid7(), 'for_centre_id' => $centre->id, 'module' => $module, 'from_day' => Country::of($centre->country)->today()->toDateString(), 'bought_by' => $by->name, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('addon_wishes')->where('centre_id', $centre->id)->where('module', $module)->delete();
        $this->modules->forget();
        $this->log->centre($by, 'package.bought', ['what' => $this->prices->title("module:{$module}")]);
    }

    /** @return Carbon The last day it is open. */
    public function stop(string $module, Centre $centre, StaffMember $by): Carbon
    {
        $this->lock($centre);
        $row = $this->row($centre, $module);

        if ($row === null || $row->until_day !== null) {
            throw new Refusal('This add-on is stopped already.');
        }

        $last = Country::of($centre->country)->today()->endOfMonth();
        DB::table('centre_addons')->where('id', $row->id)->update(['until_day' => $last->toDateString(), 'updated_at' => now()]);
        $this->log->centre($by, 'package.stopped', ['what' => $this->prices->title("module:{$module}"), 'until' => $last->format('j M Y')]);

        return $last;
    }

    /** The practice manager cannot buy, but can ask the owner. */
    public function wish(string $module, StaffMember $by): void
    {
        $this->prices->checkModule($module);
        DB::table('addon_wishes')->insertOrIgnore(['id' => (string) str()->uuid7(), 'centre_id' => $this->context->requireCentreId(), 'module' => $module, 'asked_by' => $by->id, 'created_at' => now()]);
        $this->log->centre($by, 'package.wished', ['what' => $this->prices->title("module:{$module}")]);
    }

    /** By HQ, after the centre has agreed. */
    public function changePackage(Centre $centre, string $package, HqMember $by): void
    {
        $this->lock($centre);
        $before = $centre->package;
        $allowed = $this->book->roleKeysOf($this->book->package($package)['key']);
        // HQ learns only that it does not fit, not who works there.
        $fits = $this->context->run($centre->id, fn (): bool => StaffMember::query()->where('status', '<>', 'stopped')->get()->every(fn (StaffMember $m): bool => array_diff($m->roles, $allowed) === []));

        if (! $fits) {
            throw new Refusal('Some people of this centre have roles that are not in this package. The centre must change them first.');
        }

        $centre->update(['package' => $package]);
        $this->modules->forget();
        $this->log->hq($by, 'centre.package', ['centre' => $centre->name, 'before' => $this->book->packageTitle($before), 'now' => $this->book->packageTitle($package)]);
    }

    /** @return ?object{id: string, until_day: ?string} */
    private function row(Centre $centre, string $module): ?object
    {
        $today = Country::of($centre->country)->today()->toDateString();

        /** @var ?object{id: string, until_day: ?string} */
        return DB::table('centre_addons')->where(['for_centre_id' => $centre->id, 'module' => $module])->where(fn ($q) => $q->whereNull('until_day')->orWhere('until_day', '>=', $today))->first(['id', 'until_day']);
    }

    private function lock(Centre $centre): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["package:{$centre->id}"]);
    }
}
