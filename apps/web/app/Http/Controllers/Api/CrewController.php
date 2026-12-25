<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Buying\Order;
use App\Buying\OrderReturn;
use App\Buying\ReturnDesk;
use App\Delivery\CrewMember;
use App\Delivery\CrewReport;
use App\Delivery\Delivery;
use App\Delivery\DeliveryRules;
use App\Delivery\DoorCode;
use App\Delivery\Packing;
use App\Delivery\Proofs;
use App\Delivery\Route;
use App\Delivery\SetupDesk;
use App\Delivery\SetupJob;
use App\Http\Controllers\Controller;
use App\Machines\MachineRules;
use App\Refusal;
use App\Service\Loan;
use App\Service\LoanDesk;
use App\Service\ServiceDesk;
use App\Service\ServiceJob;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use RuntimeException;

/** The delivery app: warehouse, driver and technician. The address has the crew first, so parts are read by name. */
final class CrewController extends Controller
{
    private const array SPOT = ['lat' => ['nullable', 'numeric', 'between:-90,90'], 'long' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'], 'within' => ['nullable', 'integer', 'between:0,100000']];

    public function places(Request $request, CrewReport $report): JsonResponse
    {
        return response()->json(['places' => $report->places($this->account($request)), 'ended' => $report->ended($this->account($request))]);
    }

    public function home(Request $request, CrewReport $report): JsonResponse
    {
        return response()->json($report->home($this->me($request)));
    }

    // The warehouse

    public function picks(Request $request, CrewReport $report): JsonResponse
    {
        return response()->json(['orders' => $report->picks($this->me($request))]);
    }

    public function pick(Request $request, Packing $packing, CrewReport $report): JsonResponse
    {
        return response()->json(['pick' => $report->pick(DB::transaction(fn (): Delivery => $packing->open($this->order($request), $this->me($request))))]);
    }

    public function scan(Request $request, Packing $packing, CrewReport $report): JsonResponse
    {
        $data = $request->validate(['item' => ['required', 'uuid'], 'code' => ['nullable', 'string', 'max:200'], 'amount' => ['nullable', 'integer', 'between:1,100000']], ['code.*' => 'This is too long for a number on a box.', 'amount.*' => 'Type how many you have.', 'item.*' => 'Choose the product first.']);

        return $this->packed($request, $packing, $report, fn (Delivery $d) => $packing->scan($d, $data['item'], $data['code'] ?? '', isset($data['amount']) ? (int) $data['amount'] : null));
    }

    /** Not enough on the shelf. When no other batch helps, the office hears it. */
    public function short(Request $request, Packing $packing, CrewReport $report): JsonResponse
    {
        $data = $request->validate(['item' => ['required', 'uuid'], 'there' => ['required', 'integer', 'between:0,100000']], ['there.*' => 'Type how many you found. 0 is fine.', 'item.*' => 'Choose the product first.']);

        try {
            return $this->packed($request, $packing, $report, fn (Delivery $d) => $packing->short($d, $data['item'], (int) $data['there'], $this->me($request)));
        } catch (Refusal $refusal) {
            DB::transaction(fn () => $packing->stuck($packing->open($this->order($request), $this->me($request)), $refusal->getMessage()));

            throw new Refusal($refusal->getMessage().' Your manager gets a message.');
        }
    }

    public function pack(Request $request, Packing $packing, CrewReport $report): JsonResponse
    {
        $data = $request->validate(['boxes' => ['required', 'integer', 'between:1,200'], 'degrees' => $this->degrees()], ['boxes.*' => 'Type how many boxes it is.', 'degrees.*' => 'Type the temperature, for example 4,5.']);

        return $this->packed($request, $packing, $report, fn (Delivery $d) => $packing->pack($d, (int) $data['boxes'], $this->number($data['degrees'] ?? null), $this->me($request)));
    }

    public function again(Request $request, Packing $packing, CrewReport $report): JsonResponse
    {
        DB::transaction(fn () => $packing->again($packing->open($this->order($request), $this->me($request))));

        return $this->pick($request, $packing, $report);
    }

    // The driver

    public function route(Request $request, CrewReport $report): JsonResponse
    {
        return response()->json(['route' => $report->route($this->me($request))]);
    }

    public function load(Request $request, Route $route, Packing $packing, CrewReport $report): JsonResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:40'], 'degrees' => $this->degrees()], ['label.*' => 'Scan or type the number on the box, for example BW1024.', 'degrees.*' => 'Type the temperature, for example 4,5.']);
        $me = $this->me($request);
        $wrong = DB::transaction(function () use ($route, $packing, $data, $me): ?string {
            $delivery = $route->find($data['label'], $me);
            $delivery = Delivery::query()->with('order.vendor')->lockForUpdate()->findOrFail($delivery->id);
            $why = $delivery->stage === 'packed' ? $packing->whyNotGood($delivery) : 'Somebody was faster. Open the page again.';
            $why === null && $route->load($delivery, $this->number($data['degrees'] ?? null), $me);

            return $why;
        });

        return $wrong === null ? $this->route($request, $report) : throw new Refusal($wrong);
    }

    public function unload(Request $request, Route $route, CrewReport $report): JsonResponse
    {
        DB::transaction(fn () => $route->unload($this->stop($request, true)));

        return $this->route($request, $report);
    }

    /** Each order for itself: one that was cancelled does not hold the others. */
    public function leave(Request $request, Route $route, Packing $packing, CrewReport $report): JsonResponse
    {
        $me = $this->me($request);
        $left = 0;
        $stay = [];

        foreach (Delivery::query()->where(['driver_id' => $me->id, 'stage' => 'loaded'])->orderBy('place')->pluck('id') as $id) {
            try {
                $why = DB::transaction(function () use ($id, $me, $route, $packing): ?string {
                    $order = Delivery::query()->findOrFail((string) $id)->order_id;
                    Order::query()->lockForUpdate()->findOrFail($order);
                    $delivery = Delivery::query()->with(['order.vendor', 'order.lines'])->lockForUpdate()->findOrFail((string) $id);
                    $why = $delivery->stage === 'loaded' ? $packing->whyNotGood($delivery) : null;
                    $why === null && $delivery->stage === 'loaded' && $route->leave($delivery, $me);

                    return $why;
                });
            } catch (Refusal $refusal) {
                $why = $refusal->getMessage();
                Delivery::query()->whereKey($id)->where('stage', 'loaded')->update(['stage' => 'packed', 'driver_id' => null, 'problem' => mb_substr($why, 0, 300)]);
            }

            $why === null ? $left++ : $stay[] = $why;
        }

        if ($left === 0) {
            throw new Refusal($stay === [] ? 'Nothing is in the van yet.' : implode(' ', $stay));
        }

        return response()->json(['left' => $left, 'stay' => $stay, 'route' => $report->route($me)]);
    }

    public function sort(Request $request, Route $route, CrewReport $report): JsonResponse
    {
        $data = $request->validate(['stops' => ['required', 'array', 'max:200'], 'stops.*' => ['uuid']]);
        DB::transaction(fn () => $route->sort($this->me($request), array_values($data['stops'])));

        return $this->route($request, $report);
    }

    public function handOver(Request $request, Route $route, DoorCode $code, DeliveryRules $rules, Proofs $proofs, CrewReport $report): JsonResponse
    {
        $data = $request->validate([
            ...$this->step(), 'code' => ['nullable', 'digits:6'], 'name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'given' => ['array', 'max:80'], 'given.*' => ['integer', 'between:0,100000'], 'faults' => ['array', 'max:80'], 'faults.*' => [Rule::in($rules->keys('faults'))],
            'paid' => ['nullable', Rule::in(['cash', 'card', 'later'])], 'degrees' => $this->degrees(), 'words' => ['nullable', 'string', 'max:300'], ...self::SPOT,
        ], ['code.*' => 'The code has 6 numbers.', 'name.*' => 'Type who took it.', 'words.*' => 'Use at most 300 letters.', 'degrees.*' => 'Type the temperature, for example 4,5.', 'picture.*' => 'Take the photo again, at most 12 MB.', 'faults.*' => 'Choose missing or broken.']);
        $stop = $this->stop($request);
        $jpg = $this->picture($request, $proofs);
        $right = $this->code($request, $stop, $data['code'] ?? '', $code);
        DB::transaction(fn () => $route->handOver($stop, [
            ...$this->when($request, $data), 'code' => $data['code'] ?? '', 'name' => trim($data['name']), 'given' => array_map(intval(...), $data['given'] ?? []), 'faults' => $data['faults'] ?? [], 'paid' => $data['paid'] ?? null, 'degrees' => $this->number($data['degrees'] ?? null), 'words' => trim($data['words'] ?? ''),
            'spot' => isset($data['lat'], $data['long']) ? ['lat' => round((float) $data['lat'], 5), 'long' => round((float) $data['long'], 5), 'within' => (int) ($data['within'] ?? 0)] : null,
        ], $right, $jpg, $this->me($request)));

        return $this->route($request, $report);
    }

    public function bringBack(Request $request, Route $route, DeliveryRules $rules, Proofs $proofs, CrewReport $report): JsonResponse
    {
        $data = $request->validate([...$this->step(), 'why' => ['required', Rule::in($rules->keys('why'))], 'words' => ['nullable', 'string', 'max:300']], ['why.*' => 'Say why.', 'words.*' => 'Use at most 300 letters.', 'picture.*' => 'Take the photo again, at most 12 MB.']);
        $jpg = $this->picture($request, $proofs);
        DB::transaction(fn () => $route->bringBack($this->stop($request), [...$this->when($request, $data), 'why' => $data['why'], 'words' => trim($data['words'] ?? '')], $jpg, $this->me($request)));

        return $this->route($request, $report);
    }

    // The technician

    public function jobs(Request $request, CrewReport $report): JsonResponse
    {
        return response()->json(['jobs' => $report->jobs($this->me($request)), 'work' => $report->work($this->me($request))]);
    }

    public function finish(Request $request, SetupDesk $desk, DoorCode $code, Proofs $proofs, CrewReport $report): JsonResponse
    {
        $data = $request->validate([
            ...$this->step(), 'serial' => ['required', 'string', 'max:60'], 'checks' => ['required', 'array', 'max:20'], 'checks.*' => [Rule::in(['ok', 'no', 'not'])], 'reading' => ['nullable', 'string', 'max:200'], 'words' => ['nullable', 'string', 'max:500'],
            'next_on' => ['nullable', 'date_format:Y-m-d', 'after:today'], 'name' => ['nullable', 'string', 'max:120'], 'code' => ['nullable', 'digits:6'],
        ], ['serial.*' => 'Type the serial number that stands on the machine.', 'checks.*' => 'Answer each check.', 'next_on.*' => 'The next service is a day in the future.', 'code.*' => 'The code has 6 numbers.', 'words.*' => 'Use at most 500 letters.', 'reading.*' => 'Use at most 200 letters.', 'picture.*' => 'Take the photo again, at most 12 MB.']);
        $job = SetupJob::query()->where('technician_id', $this->me($request)->id)->findOrFail($this->part($request, 'job'));
        $jpg = $this->picture($request, $proofs);
        $right = $this->code($request, $job, $data['code'] ?? '', $code);
        DB::transaction(fn () => $desk->finish($job, [
            ...$this->when($request, $data), 'serial' => $data['serial'], 'checks' => $data['checks'], 'reading' => trim($data['reading'] ?? ''), 'words' => trim($data['words'] ?? ''), 'next_on' => $data['next_on'] ?? null, 'name' => trim($data['name'] ?? ''), 'code' => $data['code'] ?? '',
        ], $right, $jpg, $this->me($request)));

        return $this->jobs($request, $report);
    }

    /** A repair or a service: safe, not safe, or it goes to the workshop. */
    public function finishService(Request $request, ServiceDesk $desk, DoorCode $code, Proofs $proofs, CrewReport $report): JsonResponse
    {
        $data = $request->validate([
            ...$this->step(), 'serial' => ['required', 'string', 'max:60'], 'checks' => ['array', 'max:20'], 'checks.*' => [Rule::in(['ok', 'no', 'not'])], 'reading' => ['nullable', 'string', 'max:200'], 'words' => ['required', 'string', 'max:500'],
            'next_on' => ['nullable', 'date_format:Y-m-d', 'after:today'], 'name' => ['nullable', 'string', 'max:120'], 'code' => ['nullable', 'digits:6'], 'away' => ['nullable', 'boolean'], 'erased' => ['nullable', 'boolean'], 'clean' => ['nullable', 'boolean'],
        ], ['serial.*' => 'Type the serial number that stands on the machine.', 'checks.*' => 'Answer each check.', 'next_on.*' => 'The next service is a day in the future.', 'code.*' => 'The code has 6 numbers.', 'words.*' => 'Say what you found and what you did, in at most 500 letters.', 'reading.*' => 'Use at most 200 letters.', 'picture.*' => 'Take the photo again, at most 12 MB.']);
        $job = ServiceJob::query()->where('technician_id', $this->me($request)->id)->findOrFail($this->part($request, 'job'));
        $jpg = $this->picture($request, $proofs);
        $right = $this->code($request, $job, $data['code'] ?? '', $code);
        DB::transaction(fn () => $desk->finish($job, [
            ...$this->when($request, $data), 'serial' => $data['serial'], 'checks' => $data['checks'] ?? [], 'reading' => trim($data['reading'] ?? ''), 'words' => trim($data['words']), 'next_on' => $data['next_on'] ?? null, 'name' => trim($data['name'] ?? ''), 'code' => $data['code'] ?? '', 'away' => $request->boolean('away'), 'erased' => $request->boolean('erased'), 'clean' => $request->boolean('clean'),
        ], $right, $jpg, $this->me($request)));

        return $this->jobs($request, $report);
    }

    // Goods that go back, and loan machines

    public function errands(Request $request, CrewReport $report): JsonResponse
    {
        return response()->json(['errands' => $report->errands($this->me($request))]);
    }

    public function finishErrand(Request $request, LoanDesk $loans, ReturnDesk $goods, DoorCode $code, Proofs $proofs, CrewReport $report, MachineRules $rules): JsonResponse
    {
        $data = $request->validate([
            ...$this->step(), 'kind' => ['required', Rule::in(['return', 'loan_out', 'loan_back'])], 'state' => ['required', Rule::in($rules->keys('states'))], 'serial' => ['nullable', 'string', 'max:60'], 'words' => ['nullable', 'string', 'max:300'], 'name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'code' => ['nullable', 'digits:6'], 'erased' => ['nullable', 'boolean'], 'clean' => ['nullable', 'boolean'],
        ], ['state.*' => 'Say in which state it is.', 'serial.*' => 'Type the serial number that stands on the machine.', 'words.*' => 'Use at most 300 letters.', 'name.*' => 'Type the name of the person at the centre.', 'code.*' => 'The code has 6 numbers.', 'picture.*' => 'Take the photo again, at most 12 MB.']);
        $me = $this->me($request);
        $id = $this->part($request, 'job');
        $about = $data['kind'] === 'return' ? OrderReturn::query()->where('collector_id', $me->id)->findOrFail($id) : Loan::query()->where('vendor_id', $me->vendor_id)->findOrFail($id);
        $jpg = $this->picture($request, $proofs);
        $right = $this->code($request, $about, $data['code'] ?? '', $code);
        $said = [...$this->when($request, $data), 'state' => $data['state'], 'serial' => $data['serial'] ?? '', 'words' => trim($data['words'] ?? ''), 'name' => trim($data['name']), 'erased' => $request->boolean('erased'), 'clean' => $request->boolean('clean')];
        DB::transaction(fn () => $about instanceof Loan ? $loans->carry($about, $data['kind'] === 'loan_out' ? 'out' : 'back', $said, $right, $jpg, $me) : $goods->take($about, $said, $right, $jpg, $me));

        return $this->errands($request, $report);
    }

    /** @param  callable(Delivery): mixed  $work */
    private function packed(Request $request, Packing $packing, CrewReport $report, callable $work): JsonResponse
    {
        DB::transaction(fn () => $work($packing->open($this->order($request), $this->me($request))));
        $delivery = Delivery::query()->where(['branch_id' => $this->me($request)->branch_id, 'order_id' => $this->part($request, 'order')])->firstOrFail();

        return response()->json(['pick' => $report->pick($delivery)]);
    }

    /** With internet a wrong code stops here. A step that comes later has happened, so it goes on without the code. */
    private function code(Request $request, Delivery|SetupJob|ServiceJob|Loan|OrderReturn $of, string $typed, DoorCode $code): bool
    {
        // Sent twice: the first one has used the code already.
        if ($typed === '' || $of->code === null || $code->isRight($of, $typed)) {
            return $typed !== '' && $of->code !== null;
        }

        return $request->boolean('late') ? false : throw new Refusal($code->words($of));
    }

    /** @return array<string, list<mixed>> */
    private function step(): array
    {
        return ['key' => ['required', 'uuid'], 'at' => ['nullable', 'date'], 'late' => ['nullable', 'boolean'], 'picture' => ['nullable', 'file', 'max:12288']];
    }

    /** @return list<string> */
    private function degrees(): array
    {
        return ['nullable', 'string', 'regex:/^\s*[-−]?\d{1,2}([.,]\d)?\s*$/u'];
    }

    private function number(?string $typed): ?float
    {
        return $typed === null || trim($typed) === '' ? null : (float) str_replace([',', '−', ' '], ['.', '-', ''], $typed);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{key: string, at: ?string, late: bool}
     */
    private function when(Request $request, array $data): array
    {
        return ['key' => (string) $data['key'], 'at' => $request->boolean('late') ? ($data['at'] ?? null) : null, 'late' => $request->boolean('late')];
    }

    private function picture(Request $request, Proofs $proofs): ?string
    {
        $file = $request->file('picture');

        return $file instanceof UploadedFile ? $proofs->draw((string) $file->get()) : null;
    }

    private function me(Request $request): CrewMember
    {
        $me = $request->attributes->get(CrewMember::class);

        return $me instanceof CrewMember ? $me : throw new RuntimeException('No branch is open.');
    }

    private function order(Request $request): Order
    {
        return Order::ofVendor($this->me($request)->vendor_id)->where('branch_id', $this->me($request)->branch_id)->findOrFail($this->part($request, 'order'));
    }

    /** Only the own route. */
    private function stop(Request $request, bool $lock = false): Delivery
    {
        return Delivery::query()->where('driver_id', $this->me($request)->id)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($this->part($request, 'stop'));
    }

    private function part(Request $request, string $name): string
    {
        $part = $request->route($name);

        return is_string($part) ? $part : abort(404);
    }
}
