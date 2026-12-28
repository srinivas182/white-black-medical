<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Employers\Employer;
use App\Employers\EmployerDay;
use App\Employers\EmployerDesk;
use App\Employers\EmployerInvoice;
use App\Employers\EmployerReport;
use App\Employers\EmployerRules;
use App\Employers\EmployerWorker;
use App\Employers\FitDesk;
use App\Employers\FitPaper;
use App\Employers\GroupDesk;
use App\Employers\InvoiceDesk;
use App\Identity\Phone;
use App\Look\Looks;
use App\Prices\Money;
use App\Prices\Service;
use App\Refusal;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Employers at the centre: who is let in, days for a group, papers about work, and invoices. */
final class EmployersController extends CentreController
{
    private const array SEE = [Ability::KeepEmployers, Ability::RegisterPatients, Ability::SignFitness, Ability::BillEmployers];

    public function index(Request $request): Response
    {
        $this->here($request, ...self::SEE);

        return Inertia::render('centre/Employers', [...$this->frame($request), 'board' => app(EmployerReport::class)->board($this->centre($request), $this->me($request))]);
    }

    public function show(Request $request): Response
    {
        $this->here($request, ...self::SEE);

        return Inertia::render('centre/Employer', [...$this->frame($request), 'employer' => app(EmployerReport::class)->one(Employer::query()->findOrFail($this->named($request, 'employer')), $this->centre($request), $this->me($request))]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->here($request, Ability::KeepEmployers);
        $employer = app(EmployerDesk::class)->open($this->about($request), $this->centre($request), $this->me($request));

        return to_route('centre.employers.one', $employer->id)->with('message', $this->done("{$employer->name} is here", 'Next: invite somebody from there, and make the first day.'));
    }

    public function update(Request $request): RedirectResponse
    {
        $this->here($request, Ability::KeepEmployers);
        $id = $this->named($request, 'employer');
        app(EmployerDesk::class)->change($id, $this->about($request), $this->centre($request), $this->me($request));

        return to_route('centre.employers.one', $id)->with('message', $this->done('Saved', 'Days that are planned already keep their price.'));
    }

    public function stop(Request $request): RedirectResponse
    {
        $this->here($request, Ability::KeepEmployers);
        $id = $this->named($request, 'employer');
        app(EmployerDesk::class)->stop($id, $this->words($request, 'Say why, in a few words.'), $this->me($request));

        return to_route('centre.employers.one', $id)->with('message', $this->done('It is stopped', 'Nobody from there can open anything here any more. You can still send the last invoice.'));
    }

    public function invite(Request $request): RedirectResponse
    {
        $this->here($request, Ability::KeepEmployers);
        $said = $request->validate(['name' => ['required', 'string', 'min:2', 'max:100'], 'phone' => ['required', 'string', 'max:30']], ['name.*' => 'Type the name.', 'phone.*' => 'Type a phone number.']);

        try {
            $phone = Phone::from($said['phone']);
        } catch (InvalidArgumentException) {
            throw new Refusal('Look at the phone number again. It needs 10 numbers, for example '.Phone::example().'.');
        }

        $id = $this->named($request, 'employer');
        $person = app(EmployerDesk::class)->invite($id, $phone, str($said['name'])->squish()->toString(), $this->centre($request), $this->me($request));

        return to_route('centre.employers.one', $id)->with('message', $this->done("{$person->name} is invited", 'The message went out. The invitation works for 7 days.'));
    }

    public function stopPerson(Request $request): RedirectResponse
    {
        $this->here($request, Ability::KeepEmployers);
        app(EmployerDesk::class)->stopPerson($this->named($request, 'contact'), $this->me($request));

        return back()->with('message', $this->done('The access is stopped', 'The next click of this person is refused.'));
    }

    public function workers(Request $request): RedirectResponse
    {
        $this->here($request, Ability::KeepEmployers, Ability::RegisterPatients);
        $typed = $request->validate(['list' => ['required', 'string', 'max:40000']], ['list.*' => 'Type or paste at least one person.'])['list'];
        $id = $this->named($request, 'employer');
        $desk = app(GroupDesk::class);
        $new = $desk->addWorkers($id, $desk->lines($typed, $this->centre($request)->country), $this->centre($request));

        return to_route('centre.employers.one', $id)->with('message', $this->done($new === 1 ? '1 person is new in the list' : "{$new} people are new in the list", 'Who stood there already is not written twice.'));
    }

    public function openDay(Request $request): RedirectResponse
    {
        $this->here($request, Ability::KeepEmployers, Ability::RegisterPatients);
        /** @var array{day: string, starts: string, ends: string, minutes: int, at_once: int, place: string, address: ?string, check: string} $said */
        $said = $request->validate([
            'day' => ['required', 'date_format:Y-m-d'], 'starts' => ['required', 'date_format:H:i'], 'ends' => ['required', 'date_format:H:i'], 'minutes' => ['required', 'integer', Rule::in(app(EmployerRules::class)->minutes)], 'at_once' => ['required', 'integer', 'between:1,20'],
            'place' => ['required', Rule::in(['here', 'there'])], 'address' => ['nullable', 'required_if:place,there', 'string', 'max:200'], 'check' => ['required', 'string', 'max:3'],
        ], ['day.*' => 'Choose a day.', 'starts.*' => 'When does it begin?', 'ends.*' => 'When does it end?', 'minutes.*' => 'How long for each person?', 'at_once.*' => 'How many people at the same time? 1 to 20.', 'place.*' => 'Where?', 'address.*' => 'Type the address where you go.', 'check.*' => 'Choose what is done.']);
        $day = app(GroupDesk::class)->openDay($this->named($request, 'employer'), [...$said, 'minutes' => (int) $said['minutes'], 'at_once' => (int) $said['at_once'], 'address' => $said['place'] === 'there' ? $said['address'] : null], $this->centre($request), $this->me($request));

        return to_route('centre.employers.day', $day->id)->with('message', $this->done('The day is open', 'The employer sees it now, and can give times to people. You can do it here too.'));
    }

    public function day(Request $request): Response
    {
        $this->here($request, ...self::SEE);

        return Inertia::render('centre/EmployerDay', [...$this->frame($request), 'day' => app(EmployerReport::class)->day(EmployerDay::query()->findOrFail($this->named($request, 'group')), $this->centre($request), $this->me($request))]);
    }

    public function closeDay(Request $request): RedirectResponse
    {
        $this->here($request, Ability::KeepEmployers, Ability::RegisterPatients);
        $day = EmployerDay::query()->findOrFail($this->named($request, 'group'));
        $told = app(GroupDesk::class)->closeDay($day->id, $this->centre($request), $this->me($request));

        return to_route('centre.employers.one', $day->employer_id)->with('message', $this->done('The day does not take place', $told === 0 ? 'Nobody got a message. Call the employer.' : "{$told} got a message. Call the employer too."));
    }

    public function give(Request $request): RedirectResponse
    {
        $this->here($request, Ability::KeepEmployers, Ability::RegisterPatients);
        $people = $request->validate(['people' => ['required', 'array', 'min:1', 'max:200'], 'people.*' => ['uuid', 'distinct']], ['people.*' => 'Choose at least one person.'])['people'];
        $day = EmployerDay::query()->findOrFail($this->named($request, 'group'));
        $many = app(GroupDesk::class)->book($day->employer_id, $day->id, array_values($people), 'centre', $this->centre($request));

        return to_route('centre.employers.day', $day->id)->with('message', $this->done($many === 1 ? '1 person has a time' : "{$many} people have a time", 'Who has a phone number in the list gets a message.'));
    }

    public function mark(Request $request): RedirectResponse
    {
        $this->here($request, Ability::RegisterPatients);
        app(GroupDesk::class)->mark($this->named($request, 'seat'), $request->validate(['state' => ['required', Rule::in(['booked', 'came', 'missed'])]])['state'], $this->centre($request), $this->me($request));

        return back();
    }

    public function file(Request $request): RedirectResponse
    {
        $this->here($request, Ability::RegisterPatients);
        $said = $request->validate(['number' => ['required', 'integer', 'min:1', 'max:999999999'], 'birth' => ['required', 'date_format:Y-m-d']], ['number.*' => 'Type the number of the file.', 'birth.*' => 'Type the birth date from the ID.']);
        $patient = app(GroupDesk::class)->file($this->named($request, 'hand'), (int) $said['number'], $said['birth'], $this->me($request));

        return back()->with('message', $this->done("It is the file of {$patient->first_name}", 'The employer does not see this.'));
    }

    public function worker(Request $request): Response
    {
        $this->here($request, Ability::RegisterPatients, Ability::SignFitness);

        return Inertia::render('centre/FitForWork', [...$this->frame($request), 'page' => app(EmployerReport::class)->paperPage(EmployerWorker::query()->findOrFail($this->named($request, 'hand')), $this->centre($request), $this->me($request))]);
    }

    public function sign(Request $request): RedirectResponse
    {
        $this->here($request, Ability::SignFitness);
        $said = $request->validate([
            'key' => ['required', 'uuid'], 'kind' => ['required', Rule::in(app(EmployerRules::class)->kinds)], 'limits' => ['nullable', 'required_if:kind,limits', 'string', 'min:3', 'max:400'], 'until' => ['nullable', 'date_format:Y-m-d'], 'replaces' => ['nullable', 'uuid'], 'looked' => ['accepted'],
        ], ['kind.*' => 'What do you decide?', 'limits.*' => 'What must this person not do at work?', 'until.*' => 'Choose a day.', 'looked.*' => 'Read it once more, with the eyes of the employer.']);
        $hand = $this->named($request, 'hand');
        $paper = app(FitDesk::class)->sign($hand, ['key' => $said['key'], 'kind' => $said['kind'], 'limits' => str($said['limits'] ?? '')->squish()->toString(), 'until' => $said['until'] ?? null, 'replaces' => $said['replaces'] ?? null], $this->centre($request), $this->me($request));

        return to_route('centre.employers.worker', $hand)->with('message', $this->done("Paper {$paper->number} is signed", 'The employer does not see it yet. First the worker reads it, and says yes.'));
    }

    public function yes(Request $request): RedirectResponse
    {
        $this->here($request, Ability::RegisterPatients, Ability::SignFitness);
        $way = $request->validate(['way' => ['required', Rule::in(['paper', 'here'])], 'read' => ['accepted']], ['way.*' => 'How did the worker say it?', 'read.*' => 'First give the paper to the worker to read.'])['way'];
        $paper = app(FitDesk::class)->yes($this->named($request, 'fitness'), $way, $this->centre($request), $this->me($request));

        return to_route('centre.employers.worker', $paper->worker_id)->with('message', $this->done('The yes is written down', 'The employer can open the paper now. The worker can stop it at any time.'));
    }

    public function no(Request $request): RedirectResponse
    {
        $this->here($request, Ability::RegisterPatients, Ability::SignFitness);
        $paper = app(FitDesk::class)->stop($this->named($request, 'fitness'), $this->me($request));

        return to_route('centre.employers.worker', $paper->worker_id)->with('message', $this->done('It is stopped', 'The employer cannot open it any more. What they printed stays with them.'));
    }

    public function paper(Request $request): Response
    {
        $this->here($request, Ability::RegisterPatients, Ability::SignFitness);
        $paper = FitPaper::query()->findOrFail($this->named($request, 'fitness'));

        return Inertia::render('FitPaper', ['paper' => app(EmployerReport::class)->paper($paper, $this->centre($request)), 'look' => app(Looks::class)->of($this->centre($request))->front(), 'back' => "/centre/employers/people/{$paper->worker_id}"]);
    }

    public function makeInvoice(Request $request): RedirectResponse
    {
        $this->here($request, Ability::BillEmployers);
        $month = $request->validate(['month' => ['required', 'date_format:Y-m-01']], ['month.*' => 'Choose a month.'])['month'];
        $invoice = app(InvoiceDesk::class)->make($this->named($request, 'employer'), $month, $this->centre($request), $this->me($request));

        return to_route('centre.employers.invoice', $invoice->id)->with('message', $this->done("Invoice E{$invoice->number} is made", 'The employer sees it now. The money goes to the account of the centre.'));
    }

    public function invoice(Request $request): Response
    {
        $this->here($request, Ability::BillEmployers);
        $invoice = EmployerInvoice::query()->findOrFail($this->named($request, 'account'));

        return Inertia::render('EmployerInvoicePaper', ['invoice' => app(EmployerReport::class)->invoice($invoice), 'look' => app(Looks::class)->of($this->centre($request))->front(), 'back' => "/centre/employers/{$invoice->employer_id}", 'may' => ['today' => app(EmployerDesk::class)->today($this->centre($request))]]);
    }

    public function paid(Request $request): RedirectResponse
    {
        $this->here($request, Ability::BillEmployers);
        $said = $request->validate(['day' => ['required', 'date_format:Y-m-d'], 'seen' => ['accepted']], ['day.*' => 'Choose the day on which the money came.', 'seen.*' => 'Look in the account first.']);
        app(InvoiceDesk::class)->paid($this->named($request, 'account'), $said['day'], $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Paid', 'It is written down.'));
    }

    public function credit(Request $request): RedirectResponse
    {
        $this->here($request, Ability::BillEmployers);
        app(InvoiceDesk::class)->credit($this->named($request, 'account'), $this->words($request, 'Say why, in a few words. The employer reads it.'), $this->centre($request), $this->me($request));

        return back()->with('message', $this->done('Taken back, with a credit note', 'You can make a new invoice for the same month.'));
    }

    /** @return array{name: string, contact: string, address: ?string, vat_number: ?string, agreed_on: string, until: string, pay_days: int, checks: list<array{name: string, cents: int, vat_kind: string}>} */
    private function about(Request $request): array
    {
        $rules = app(EmployerRules::class);
        $said = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'], 'contact' => ['required', 'string', 'max:160'], 'address' => ['nullable', 'string', 'max:300'], 'vat_number' => ['nullable', 'digits:10'], 'agreed_on' => ['required', 'date_format:Y-m-d'], 'until' => ['required', 'date_format:Y-m-d'], 'pay_days' => ['required', 'integer', Rule::in($rules->payDays)],
            'checks' => ['required', 'array', 'min:1', "max:{$rules->number('checksMost')}"], 'checks.*.name' => ['required', 'string', 'min:3', 'max:80'], 'checks.*.price' => ['required', 'string', 'max:20', $this->price(...)], 'checks.*.vat_kind' => ['required', Rule::in(Service::VAT_KINDS)],
        ], ['name.*' => 'Type the name of the employer.', 'contact.*' => 'Type a name and a phone number.', 'vat_number.*' => 'A VAT number has 10 numbers. Or leave it out.', 'agreed_on.*' => 'Choose the day on which you both signed.', 'until.*' => 'Choose the last day.', 'pay_days.*' => 'Until when do they pay?', 'checks.*.name.*' => 'Type what is done, in plain words.', 'checks.*.price.*' => 'Type a price, for example 450.', 'checks.*.vat_kind.*' => 'Choose the VAT.', 'checks.required' => 'Type at least one thing that you do for them.', 'checks.max' => 'At most 10.']);

        return ['name' => str($said['name'])->squish()->toString(), 'contact' => str($said['contact'])->squish()->toString(), 'address' => ($said['address'] ?? '') === '' ? null : trim((string) $said['address']), 'vat_number' => $said['vat_number'] ?? null, 'agreed_on' => $said['agreed_on'], 'until' => $said['until'], 'pay_days' => (int) $said['pay_days'],
            'checks' => array_values(array_map(fn (array $c): array => ['name' => str($c['name'])->squish()->toString(), 'cents' => Money::parse($c['price']), 'vat_kind' => $c['vat_kind']], $said['checks']))];
    }

    /** @param  Closure(string): void  $fail */
    private function price(string $field, mixed $typed, Closure $fail): void
    {
        try {
            is_string($typed) && Money::parse($typed) > 0 || $fail('Type a price, for example 450.');
        } catch (InvalidArgumentException) {
            $fail('Type a price, for example 450.');
        }
    }

    private function words(Request $request, string $say): string
    {
        return str($request->validate(['words' => ['required', 'string', 'min:3', 'max:200']], ['words.*' => $say])['words'])->squish()->toString();
    }

    private function here(Request $request, Ability ...$one): void
    {
        abort_unless(array_filter($one, fn (Ability $a): bool => $this->me($request)->may($a)) !== [], 403);
        abort_unless(app(EmployerDesk::class)->on($this->centre($request)), 404);
    }
}
