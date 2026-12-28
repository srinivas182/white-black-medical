<?php

declare(strict_types=1);

namespace App\ClaimTrial;

use App\Claims\SwitchGate;
use App\Connections\Catalogue;
use App\Country\Country;
use App\Refusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** For HQ: how far each switch is, from the first trial to the certificate and the medical aids that are open. */
final readonly class TrialReport
{
    public function __construct(private TrialRules $rules, private Catalogue $catalogue, private SwitchGate $gate) {}

    /** @return array<string, mixed> */
    public function page(string $service, bool $decides): array
    {
        $services = $this->services();
        $service = in_array($service, array_column($services, 'key'), true) ? $service : ($services[0]['key'] ?? '');
        $runs = SwitchTrialRun::query()->where('service', $service)->orderByDesc('created_at')->orderByDesc('id')->limit(8)->get();
        $last = $runs->first();
        $certificate = $this->gate->certificate($service);

        return [
            'services' => $services, 'service' => $service, 'real' => $service !== '' && $service !== SwitchGate::TEST, 'today' => Country::here()->today()->toDateString(), 'decides' => $decides,
            'last' => $last === null ? null : $this->run($last), 'before' => array_values($runs->map(fn (SwitchTrialRun $r): array => ['id' => $r->id, 'at' => $this->time($r->created_at), 'by' => $r->by, 'version' => $r->version, 'good' => $r->good, 'cases' => $r->cases])->all()),
            'certificate' => $certificate === null ? null : $this->certificate($certificate),
            'old' => array_values(SwitchCertificate::query()->where('service', $service)->when($certificate !== null, fn ($q) => $q->whereKeyNot($certificate?->id))->orderByDesc('day')->orderByDesc('id')->limit(10)->get()->map($this->certificate(...))->all()),
            'aids' => array_values(SwitchAid::query()->where('service', $service)->whereNull('stopped_at')->orderBy('scheme')->orderBy('id')->get()->map(fn (SwitchAid $a): array => ['id' => $a->id, 'scheme' => $a->scheme, 'by' => $a->by, 'at' => $this->time($a->created_at)])->all()),
        ];
    }

    /** @return array<string, mixed> For the switch, on paper */
    public function paper(string $id): array
    {
        $run = SwitchTrialRun::query()->findOrFail($id);

        return ['run' => $this->run($run), 'service' => collect($this->services())->firstWhere('key', $run->service)['title'] ?? $run->service, 'test' => $run->service === SwitchGate::TEST, 'today' => Country::here()->today()->toDateString()];
    }

    /** Copied from the paper of the switch. Only for a switch whose newest trial has passed every case. */
    public function certify(string $service, string $person, string $number, string $day, ?string $until, string $by): void
    {
        $this->isReal($service);
        $day > Country::here()->today()->toDateString() && throw new Refusal('This day has not come yet.');
        $until !== null && $until < $day && throw new Refusal('It cannot end before it begins.');
        $run = SwitchTrialRun::query()->where('service', $service)->orderByDesc('created_at')->orderByDesc('id')->first();
        $run !== null && $run->good === $run->cases || throw new Refusal('The newest trial has not passed every case. Run it again first.');
        DB::transaction(function () use ($service, $person, $number, $day, $until, $by, $run): void {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["switch:{$service}"]);
            $this->gate->certificate($service) === null || throw new Refusal('There is a certificate already. End that one first.');
            SwitchCertificate::create(['service' => $service, 'person' => $person, 'number' => $number, 'day' => $day, 'until' => $until, 'trial_id' => $run->id, 'by' => $by]);
        });
    }

    /** From this moment nothing goes to this switch any more. Centres send by hand. */
    public function stop(string $id, string $why, string $by): void
    {
        SwitchCertificate::query()->whereNull('stopped_at')->findOrFail($id)->update(['stopped_at' => now(), 'stopped_by' => $by, 'why' => $why]);
    }

    public function open(string $service, string $scheme, string $by): void
    {
        $this->isReal($service);
        $this->gate->isApproved($service) || throw new Refusal('First write down the certificate of this switch.');
        $plain = SwitchGate::plain($scheme);
        $plain === '' && throw new Refusal('Type the name of the medical aid.');
        SwitchAid::query()->where(['service' => $service, 'plain' => $plain])->whereNull('stopped_at')->exists() && throw new Refusal('This medical aid is open already.');
        SwitchAid::create(['service' => $service, 'scheme' => $scheme, 'plain' => $plain, 'by' => $by]);
    }

    public function shut(string $id, string $why, string $by): void
    {
        SwitchAid::query()->whereNull('stopped_at')->findOrFail($id)->update(['stopped_at' => now(), 'stopped_by' => $by, 'why' => $why]);
    }

    /** @return list<array{key: string, title: string}> */
    private function services(): array
    {
        foreach ($this->catalogue->kinds(false) as $k) {
            if ($k['kind'] === 'claims') {
                return array_map(fn (array $s): array => ['key' => $s['key'], 'title' => $s['key'] === SwitchGate::TEST ? 'Our own test switch' : $s['title']], $k['services']);
            }
        }

        return [];
    }

    private function isReal(string $service): void
    {
        $service !== SwitchGate::TEST && in_array($service, array_column($this->services(), 'key'), true) || throw new Refusal('Only a real switch gives a certificate. None is chosen yet.');
    }

    /** @return array<string, mixed> */
    private function run(SwitchTrialRun $r): array
    {
        $rules = array_column($this->rules->cases, null, 'key');

        return ['id' => $r->id, 'at' => $this->time($r->created_at), 'by' => $r->by, 'version' => $r->version, 'good' => $r->good, 'cases' => array_map(fn (array $d): array => [
            ...$d, 'title' => $rules[$d['key']]['title'] ?? $d['key'], 'wants' => $rules[$d['key']]['wants'] ?? '', 'group' => $this->rules->groups[$rules[$d['key']]['group'] ?? ''] ?? '',
        ], $r->body)];
    }

    /** @return array<string, mixed> */
    private function certificate(SwitchCertificate $c): array
    {
        return [...$c->only(['id', 'person', 'number', 'day', 'until', 'by', 'why']), 'stopped' => $c->stopped_at === null ? null : $this->time($c->stopped_at), 'stoppedBy' => (string) $c->stopped_by];
    }

    private function time(Carbon $at): string
    {
        return $at->copy()->setTimezone(Country::zone())->format('Y-m-d H:i');
    }
}
