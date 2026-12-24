<?php

declare(strict_types=1);

namespace App\Safety;

use App\Access\Ability;
use App\Activity\ActivityLog;
use App\Bills\BillSettings;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Connections\Catalogue;
use App\Connections\CentreConnection;
use App\Connections\SendFailed;
use App\Country\Country;
use App\Messages\Messenger;
use App\Online\OnlineDesk;
use App\Refusal;
use App\Tenancy\CentreContext;
use Illuminate\Support\Collection;

/**
 * A new account for the money of patients needs a second person and a waiting time, because this is a common fraud.
 * See docs/decisions/0002. Until then the old account goes on. Everybody who may stop it gets a message.
 */
final readonly class MoneyChanges
{
    public const int HOURS = 24;

    /** Nobody else is there to say yes, so there is more time to notice. */
    public const int HOURS_ALONE = 72;

    private const array OPEN = ['waiting', 'agreed'];

    public function __construct(private ActivityLog $log, private Messenger $messenger, private CentreContext $context, private Catalogue $catalogue) {}

    /** The very first account starts at once: no money goes anywhere yet. */
    public function needed(string $kind): bool
    {
        $has = $kind === 'online' ? CentreConnection::query()->where('kind', 'online')->exists() : BillSettings::current()->bank_details !== null;

        return $has || MoneyChange::query()->where('kind', $kind)->exists();
    }

    /** @param  array{service?: string, keys?: array<string, string>, bank?: ?string}  $new */
    public function ask(string $kind, array $new, StaffMember $by): MoneyChange
    {
        if (MoneyChange::query()->where('kind', $kind)->whereIn('state', self::OPEN)->lockForUpdate()->exists()) {
            throw new Refusal('A change is on its way already. Stop that one first.');
        }

        if (isset($new['service'], $new['keys'])) {
            try {
                $this->catalogue->payments($new['service'])->test($new['keys']);
            } catch (SendFailed $failed) {
                throw new Refusal($failed->getMessage().' Nothing was changed.');
            }
        }

        $alone = $this->others($by)->isEmpty();
        $change = MoneyChange::create(['kind' => $kind, 'new' => $new, 'state' => $alone ? 'agreed' : 'waiting', 'asked_by' => $by->id, 'starts_at' => $alone ? now()->addHours(self::HOURS_ALONE) : null]);
        $this->log->centre($by, 'money.change_asked', ['what' => $this->title($kind)]);
        $centre = Centre::query()->findOrFail($this->context->requireCentreId());

        foreach ($this->others($by)->push($by) as $person) {
            $this->messenger->toStaff('money_change', ['centre' => $centre->name, 'link' => route('centre.bills')], $person->phone);
        }

        return $change;
    }

    public function agree(MoneyChange $change, StaffMember $by): void
    {
        $change = $this->open($change);

        if ($change->state !== 'waiting') {
            throw new Refusal('Somebody else has answered already.');
        }

        if ($change->asked_by === $by->id) {
            throw new Refusal('Somebody else has to say yes to your change.');
        }

        $change->update(['state' => 'agreed', 'agreed_by' => $by->id, 'starts_at' => now()->addHours(self::HOURS)]);
        $this->log->centre($by, 'money.change_agreed', ['what' => $this->title($change->kind)]);
    }

    public function stop(MoneyChange $change, StaffMember $by): void
    {
        $change = $this->open($change);
        $change->update(['state' => 'stopped', 'stopped_by' => $by->id, 'new' => []]);
        $this->log->centre($by, 'money.change_stopped', ['what' => $this->title($change->kind)]);
    }

    /** Called by the scheduler. */
    public function start(MoneyChange $change, Country $country): void
    {
        $change = MoneyChange::query()->lockForUpdate()->findOrFail($change->id);

        if ($change->state !== 'agreed' || $change->starts_at === null || $change->starts_at->isFuture()) {
            return;
        }

        if ($change->kind === 'online') {
            // Payments that are under way belong to the old account, so they are asked for before the keys change.
            foreach (app(OnlineDesk::class)->watched() as $try) {
                try {
                    app(OnlineDesk::class)->look($try, $country);
                } catch (SendFailed) {
                }
            }

            CentreConnection::query()->updateOrCreate(['kind' => 'online'], ['service' => $change->new['service'] ?? '', 'keys' => $change->new['keys'] ?? [], 'active' => true, 'tested_at' => $change->created_at, 'test_ok' => true, 'test_note' => null]);
        } else {
            BillSettings::current()->fill(['bank_details' => $change->new['bank'] ?? null])->save();
        }

        // The new keys stand in the connection now. A second copy is not needed.
        $change->update(['state' => 'done', 'new' => []]);
        $this->log->centre(null, 'money.change_done', ['what' => $this->title($change->kind)], 'Black and White Medicals');
    }

    /** @return list<array<string, mixed>> */
    public function report(StaffMember $me, Country $country): array
    {
        if (! $me->may(Ability::AgreeToMoneyChange)) {
            return [];
        }

        $names = StaffMember::query()->get()->mapWithKeys(fn (StaffMember $m): array => [$m->id => $m->name]);

        return array_values(MoneyChange::query()->whereIn('state', self::OPEN)->oldest()->get()->map(fn (MoneyChange $c): array => [
            'id' => $c->id, 'kind' => $c->kind, 'title' => $this->title($c->kind), 'state' => $c->state, 'asker' => $names[$c->asked_by] ?? '', 'agreedBy' => $c->agreed_by === null ? null : $names[$c->agreed_by] ?? '',
            // The second person must see where the money will go. A secret is never shown.
            'new' => $c->kind === 'bank' ? ($c->new['bank'] ?? 'No bank details on bills') : $this->catalogue->offer('online', $c->new['service'] ?? '')['title'].(isset($c->new['keys']['email']) ? ', '.$c->new['keys']['email'] : ''),
            'starts' => $c->starts_at?->copy()->setTimezone($country->timezone)->format('D j M, H:i'), 'mayAgree' => $c->state === 'waiting' && $c->asked_by !== $me->id,
        ])->all());
    }

    private function open(MoneyChange $change): MoneyChange
    {
        $change = MoneyChange::query()->lockForUpdate()->findOrFail($change->id);

        return in_array($change->state, self::OPEN, true) ? $change : throw new Refusal('This change is finished already.');
    }

    /** @return Collection<int, StaffMember> */
    private function others(StaffMember $by): Collection
    {
        return StaffMember::query()->where('status', 'active')->whereKeyNot($by->id)->get()->toBase()->filter(fn (StaffMember $m): bool => $m->may(Ability::AgreeToMoneyChange))->values();
    }

    private function title(string $kind): string
    {
        return $kind === 'online' ? 'the account for online payment' : 'the bank details on bills';
    }
}
