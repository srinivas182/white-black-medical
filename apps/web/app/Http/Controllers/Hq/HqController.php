<?php

declare(strict_types=1);

namespace App\Http\Controllers\Hq;

use App\Access\HqAbility;
use App\Access\RoleBook;
use App\Agents\Agents;
use App\Ask\Leads;
use App\Booking\BookingWatch;
use App\Buying\LateReport;
use App\Country\CountryKit;
use App\FirstWeeks\TrainingReport;
use App\Fixes\FixReport;
use App\Http\Controllers\Controller;
use App\Identity\HqMember;
use App\Joining\JoinRequest;
use App\Library\Library;
use App\Partners\Partners;
use App\Protection\Protection;
use App\Protection\ProtectionReport;
use App\Safety\NoticeReport;
use App\SafetyReview\ReviewPages;
use App\Shop\StoreReport;
use App\Start\StartReport;
use App\Support\HelpRequest;
use App\Updates\UpdateReport;
use App\Watch\WatchReport;
use App\Website\NewsPiece;
use App\Website\WebsiteVersion;
use Illuminate\Http\Request;
use RuntimeException;

/** Base for every page of HQ. */
abstract class HqController extends Controller
{
    public function __construct(protected readonly RoleBook $roles) {}

    protected function me(Request $request): HqMember
    {
        $me = $request->attributes->get(HqMember::class);

        return $me instanceof HqMember ? $me : throw new RuntimeException('HQ is not open.');
    }

    protected function allow(Request $request, HqAbility $ability): void
    {
        abort_unless($this->me($request)->may($ability), 403);
    }

    /** @return array{me: array{name: string, role: string}, partners: bool, maySite: bool, openSite: int, openLaunch: int, openTraining: int, openFixes: int, mayOpen: bool, mayWatch: bool, openAlarms: int, maySeeRequests: bool, maySet: bool, maySeeInvoices: bool, mayStore: bool, mayHelp: bool, openHelp: int, openStarts: int, openRequests: int, openStore: int, maySafety: bool, openSafety: int, openReview: int, mayProtect: bool, openProtect: int, mayUpdate: bool, openUpdates: int, mayCountries: bool, mayTrends: bool, mayWords: bool, library: ?int} */
    protected function frame(Request $request): array
    {
        $me = $this->me($request);
        $sees = $me->may(HqAbility::HandleRequests);
        $store = $me->may(HqAbility::HandleStore);

        return [
            'me' => ['name' => $me->name, 'role' => $this->roles->title($me->role)],
            'openTraining' => $me->may(HqAbility::OpenCentres) ? app(TrainingReport::class)->waiting() : 0, 'openFixes' => $me->may(HqAbility::HandleHelp) ? app(FixReport::class)->waiting() : 0,
            'openLaunch' => $me->may(HqAbility::OpenCentres) ? app(BookingWatch::class)->failures(3) : 0,
            'mayOpen' => $me->may(HqAbility::OpenCentres), 'maySeeRequests' => $sees, 'maySet' => $me->may(HqAbility::ManageSettings), 'maySeeInvoices' => $me->may(HqAbility::HandleInvoices),
            'mayHelp' => $help = $me->may(HqAbility::HandleHelp), 'openHelp' => $help ? HelpRequest::query()->where('stage', 'open')->count() : 0,
            'mayStore' => $store, 'openStore' => $store ? app(StoreReport::class)->waiting() : 0,
            'mayMove' => $moves = $me->may(HqAbility::MoveOrders), 'openLate' => $moves ? app(LateReport::class)->waiting() : 0,
            'maySafety' => $safety = $me->may(HqAbility::HandleSafety), 'openSafety' => $safety ? app(NoticeReport::class)->waiting() : 0,
            'openReview' => $safety ? app(ReviewPages::class)->waiting() : 0,
            'mayProtect' => $protects = $safety && app(Protection::class)->on(), 'openProtect' => $protects ? app(ProtectionReport::class)->waiting() : 0,
            'mayUpdate' => $updates = $me->may(HqAbility::HandleUpdates), 'openUpdates' => $updates ? app(UpdateReport::class)->waiting() : 0,
            'openStarts' => $me->may(HqAbility::OpenCentres) ? app(StartReport::class)->waiting() : 0,
            'library' => $help && app(Library::class)->isThere() ? app(Library::class)->waitingForUs() : null,
            'maySite' => $site = $me->may(HqAbility::WriteWebsite), 'openSite' => $site ? WebsiteVersion::query()->where('state', 'asked')->where('made_by', '<>', $me->id)->count() + NewsPiece::query()->where('state', 'asked')->where('made_by', '<>', $me->id)->count() : 0,
            'openLeads' => $me->may(HqAbility::KeepPartners) ? app(Leads::class)->waiting() : null,
            'agents' => ($me->may(HqAbility::KeepPartners) || $me->may(HqAbility::HandleInvoices)) && app(Agents::class)->isThere(),
            'partners' => ($me->may(HqAbility::KeepPartners) || $me->may(HqAbility::HandleInvoices)) && app(Partners::class)->isThere(),
            'mayWatch' => $watches = $me->may(HqAbility::KeepRunning), 'openAlarms' => $watches ? app(WatchReport::class)->waiting() : 0,
            'mayCountries' => $me->may(HqAbility::KeepCountries) && app(CountryKit::class)->on(), 'mayTrends' => $me->may(HqAbility::SeeTrends), 'mayWords' => $me->may(HqAbility::CheckWords),
            'openRequests' => $sees ? JoinRequest::query()->whereIn('stage', JoinRequest::OPEN)->count() : 0,
        ];
    }
}
