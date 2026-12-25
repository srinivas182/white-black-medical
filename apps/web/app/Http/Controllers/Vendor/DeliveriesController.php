<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Buying\Order;
use App\Delivery\CrewMember;
use App\Delivery\CrewReport;
use App\Delivery\CrewTeam;
use App\Delivery\Delivery;
use App\Delivery\DeliveryReport;
use App\Delivery\DeliveryRules;
use App\Delivery\Planning;
use App\Delivery\Proofs;
use App\Delivery\SetupDesk;
use App\Delivery\SetupJob;
use App\Identity\Phone;
use App\Refusal;
use App\Updates\Updates;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as File;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Drivers, routes, proofs and machines. A branch sees only its own. */
final class DeliveriesController extends VendorController
{
    public function index(Request $request, DeliveryReport $report): Response
    {
        $this->mustBeOn($request);
        $at = $request->string('branch')->toString();

        return Inertia::render('vendor/Deliveries', [...$this->frame($request), ...$report->page($this->me($request), $this->vendor($request)->branches()->where('id', preg_match('/^[0-9a-f-]{36}$/', $at) === 1 ? $at : null)->value('id'))]);
    }

    public function plan(Request $request, string $order, Planning $planning): RedirectResponse
    {
        $this->mustBeOn($request);
        $data = $request->validate(['driver' => ['nullable', 'uuid'], 'day' => $this->day()], ['driver.*' => 'Choose a driver.', 'day.*' => 'Choose today or a later day.']);
        $driver = isset($data['driver']) ? $this->crew($request, $data['driver']) : null;
        DB::transaction(fn () => $planning->plan($this->order($request, $order), $driver, $data['day'], $this->me($request)));

        return back()->with('message', $this->done('Planned', $driver === null ? 'Any driver of the branch can take it.' : "{$driver->name} sees it in the app."));
    }

    public function planJob(Request $request, string $job, SetupDesk $desk): RedirectResponse
    {
        $this->mustBeOn($request);
        $data = $request->validate(['technician' => ['required', 'uuid'], 'day' => $this->day()], ['technician.*' => 'Choose a technician.', 'day.*' => 'Choose today or a later day.']);
        $who = $this->crew($request, $data['technician']);
        DB::transaction(fn () => $desk->plan($this->job($request, $job), $who, $data['day'], $this->me($request)));

        return back()->with('message', $this->done('Planned', "{$who->name} sees it in the app. The centre gets a message."));
    }

    public function solved(Request $request, string $delivery, Planning $planning): RedirectResponse
    {
        DB::transaction(fn () => $planning->solved($this->delivery($request, $delivery), $this->me($request)));

        return back()->with('message', $this->done('Solved', 'It is written down with your name.'));
    }

    public function cash(Request $request, string $crew, Planning $planning): RedirectResponse
    {
        $total = (int) $request->validate(['total' => ['required', 'integer', 'min:1']])['total'];
        DB::transaction(fn () => $planning->takeCash($this->crew($request, $crew), $total, $this->me($request)));

        return back()->with('message', $this->done('You have the cash', 'It is written down with your name.'));
    }

    public function invite(Request $request, CrewTeam $team, DeliveryRules $rules): RedirectResponse
    {
        $this->mustBeOn($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'phone' => ['required', 'string', 'max:30'], 'branch' => ['required', 'uuid'], 'duties' => ['required', 'array', 'min:1', 'max:3'], 'duties.*' => ['distinct', Rule::in($rules->keys('duties'))]],
            ['name.*' => 'Type the name.', 'phone.*' => 'Type the phone number.', 'branch.*' => 'Choose the branch.', 'duties.*' => 'Choose the work.', 'duties' => 'Choose the work.']);

        try {
            $phone = Phone::from($data['phone'], $this->vendor($request)->country);
        } catch (InvalidArgumentException) {
            return back()->withErrors(['phone' => 'Check the number. It has 10 digits, for example 082 123 4567.']);
        }

        $own = $this->me($request)->branch_id;
        $branch = $this->vendor($request)->branches()->with('vendor')->when($own, fn ($q, string $id) => $q->whereKey($id))->findOrFail((string) $data['branch']);
        DB::transaction(fn () => $team->invite($branch, $phone, trim($data['name']), array_values($data['duties']), $this->me($request)));

        return back()->with('message', $this->done('Invited', 'They open the delivery app and sign in with this phone number, within 7 days.'));
    }

    public function stop(Request $request, string $crew, CrewTeam $team): RedirectResponse
    {
        DB::transaction(fn () => $team->stop($this->crew($request, $crew), $this->me($request)));

        return back()->with('message', $this->done('Stopped', 'The app is closed for this person from now on.'));
    }

    public function photo(Request $request, string $delivery, Proofs $proofs): File
    {
        return self::picture($proofs->read($this->delivery($request, $delivery)));
    }

    public function machinePhoto(Request $request, string $job, Proofs $proofs): File
    {
        return self::picture($proofs->read($this->job($request, $job)));
    }

    public function certificate(Request $request, string $job, DeliveryReport $report): Response
    {
        return Inertia::render('Certificate', ['c' => $report->certificate($this->job($request, $job)), 'side' => 'vendor']);
    }

    /** For the boxes. */
    public function label(Request $request, string $order): Response
    {
        $o = $this->order($request, $order);
        $file = Delivery::query()->where('order_id', $o->id)->firstOrFail();
        $file->boxes > 0 && in_array($o->stage, ['accepted', 'on_way'], true) || throw new Refusal('There is nothing to print now. It has to be packed first.');

        return Inertia::render('vendor/Label', ['order' => $o->id, 'pictures' => array_map(fn (int $n): string => self::code("BW{$o->number}/{$n}"), range(1, $file->boxes)), 'number' => $o->number, 'boxes' => $file->boxes, 'cold' => $file->cold, 'centre' => $o->centre_name, 'door' => $o->delivery, 'from' => ['name' => $o->vendor->name, 'branch' => $o->branch?->name, 'phone' => $o->branch->phone ?? $o->vendor->phone]]);
    }

    public static function picture(?string $jpg): File
    {
        abort_if($jpg === null, 404);

        return response($jpg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private static function code(string $text): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($text);

        return substr($svg, (int) strpos($svg, '<svg'));
    }

    private function mustBeOn(Request $request): void
    {
        abort_unless(app(Updates::class)->has(CrewReport::UPDATE, $this->vendor($request)), 404);
    }

    /** @return list<string> */
    private function day(): array
    {
        $today = now('Africa/Johannesburg');

        return ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before:'.$today->copy()->addYear()->toDateString()];
    }

    private function order(Request $request, string $id): Order
    {
        return Order::ofVendor($this->vendor($request)->id)->with(['vendor', 'branch'])->when($this->me($request)->branch_id, fn ($q, string $b) => $q->where('branch_id', $b))->findOrFail($id);
    }

    private function delivery(Request $request, string $id): Delivery
    {
        return Delivery::query()->with('order')->where('vendor_id', $this->vendor($request)->id)->when($this->me($request)->branch_id, fn ($q, string $b) => $q->where('branch_id', $b))->where(fn ($q) => $q->whereKey($id)->orWhere('order_id', $id))->firstOrFail();
    }

    private function job(Request $request, string $id): SetupJob
    {
        return SetupJob::query()->with('order.vendor')->where('vendor_id', $this->vendor($request)->id)->when($this->me($request)->branch_id, fn ($q, string $b) => $q->where('branch_id', $b))->findOrFail($id);
    }

    private function crew(Request $request, string $id): CrewMember
    {
        return CrewMember::query()->where('vendor_id', $this->vendor($request)->id)->when($this->me($request)->branch_id, fn ($q, string $b) => $q->where('branch_id', $b))->findOrFail($id);
    }
}
