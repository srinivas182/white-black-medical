<?php

declare(strict_types=1);

namespace App\Push;

use App\Centres\Centre;
use App\Connections\Catalogue;
use App\Connections\Connection;
use App\Connections\Connections;
use App\Connections\PushService;
use App\Country\Country;
use App\Identity\Account;
use App\Identity\AppToken;
use App\Identity\Phone;
use App\Messages\Message;
use App\Refusal;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Notifications. One more way for the messages that Messenger sends, with words that say nothing about anybody. */
final readonly class PushDesk
{
    public const string UPDATE = 'phone-notices';

    public function __construct(private PushRules $rules, private Connections $connections, private Catalogue $catalogue, private CentreContext $context, private Updates $updates) {}

    /** Would this message reach a phone with our app? */
    public function fits(string $template, string $phone): bool
    {
        return isset($this->rules->texts[$template]) && $this->isOn() && $this->phones($template, $phone)->isNotEmpty();
    }

    /** The service of HQ is connected: the apps belong to HQ, so a centre has none of its own. */
    public function connection(): ?Connection
    {
        return $this->connections->ready('push', true);
    }

    private function isOn(): bool
    {
        if ($this->connection() === null) {
            return false;
        }

        $id = $this->context->currentCentreId();

        // HQ itself writes without a centre. That works as soon as the first centres have it.
        return $id === null ? $this->updates->out()->has(self::UPDATE) || $this->updates->rows()->get(self::UPDATE)?->state === 'done' : $this->updates->has(self::UPDATE, Centre::query()->findOrFail($id));
    }

    /**
     * Puts it on every phone of this person that wants it.
     *
     * @return bool Did at least one phone get it?
     */
    public function send(Message $message, ?string $centreId): bool
    {
        $connection = $this->connection();
        $text = $this->rules->texts[$message->template] ?? null;
        $phones = $text === null || $connection === null ? new Collection : $this->phones($message->template, $message->phone);

        if ($text === null || $connection === null || $phones->isEmpty()) {
            return false;
        }

        $group = $this->rules->groups[$text['group']];
        $urgent = $group['always'] ?? false;
        $night = self::isNight(Country::of(config()->string('platform.country')));
        $note = (string) str()->uuid();
        $answers = $this->service($connection)->send($connection->keys, array_values($phones->map(fn (PushPhone $p): array => [
            'to' => $p->address, 'title' => $this->rules->title, 'words' => $group['words'], 'note' => $note, 'quiet' => $night && $p->quiet && ! $urgent, 'urgent' => $urgent,
        ])->all()));
        $reached = false;

        foreach ($phones->values() as $i => $phone) {
            $answers[$i]['gone'] && $phone->delete();

            if ($answers[$i]['id'] !== null) {
                $reached = true;
                DB::table('push_tickets')->insertOrIgnore(['id' => $answers[$i]['id'], 'for_centre_id' => $centreId, 'message_id' => $message->id, 'push_phone_id' => $phone->id, 'created_at' => now()]);
            }
        }

        $reached && DB::table('push_notes')->insert(['id' => $note, 'account_id' => $phones->firstOrFail()->account_id, 'open' => $text['open'], 'created_at' => now()]);

        return $reached;
    }

    /** From the own settings, to see that it works. */
    public function sample(PushPhone $phone): void
    {
        $connection = $this->connection() ?? throw new Refusal('Notifications are not switched on yet. Messages come by WhatsApp and SMS.');
        [$answer] = $this->service($connection)->send($connection->keys, [['to' => $phone->address, 'title' => $this->rules->title, 'words' => 'This is a test. It works.', 'note' => (string) str()->uuid(), 'quiet' => false, 'urgent' => false]]);

        if ($answer['id'] === null) {
            $answer['gone'] && $phone->delete();

            throw new Refusal('This phone did not take it. Turn notifications off and on again.');
        }
    }

    /**
     * One phone belongs to one person: whoever signed in on it last. So the one before gets nothing on it any more.
     *
     * @param  list<string>  $off
     */
    public function keep(Account $account, AppToken $token, string $app, ?string $address, array $off, bool $quiet): PushPhone
    {
        $always = array_keys(array_filter($this->rules->groups, fn (array $g): bool => $g['always'] ?? false));
        $values = ['off' => array_values(array_intersect(array_diff($off, $always), array_column($this->rules->of($app), 'key'))), 'quiet' => $quiet];

        if ($address === null) {
            $phone = $this->here($token) ?? throw new Refusal('Turn notifications on first.');
            $phone->update($values);

            return $phone;
        }

        return DB::transaction(function () use ($account, $token, $app, $address, $values): PushPhone {
            $index = hash_hmac('sha256', "push:{$address}", config()->string('app.key'));
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', [$index]);
            PushPhone::query()->where('address_index', $index)->orWhere('token_id', $token->id)->delete();

            return PushPhone::create(['account_id' => $account->id, 'token_id' => $token->id, 'app' => $app, 'address' => $address, 'address_index' => $index, ...$values]);
        });
    }

    public function here(AppToken $token): ?PushPhone
    {
        return PushPhone::query()->where('token_id', $token->id)->first();
    }

    /** Where to go after a tap. Only the person who got it hears it. */
    public function open(Account $account, string $note): string
    {
        return (string) (DB::table('push_notes')->where(['id' => $note, 'account_id' => $account->id])->value('open') ?? '/');
    }

    public function service(Connection $connection): PushService
    {
        return $this->catalogue->push($connection->service);
    }

    /** @return Collection<int, PushPhone> */
    private function phones(string $template, string $phone): Collection
    {
        $group = $this->rules->texts[$template]['group'];
        $always = $this->rules->groups[$group]['always'] ?? false;
        $account = Account::query()->where('phone_index', Phone::from($phone, config()->string('platform.country'))->index())->whereNull('leave_on')->select('id');

        // A sign-in that has ended by itself gets nothing, also when its row is still there.
        return PushPhone::query()->whereIn('account_id', $account)->where('app', $this->rules->groups[$group]['app'])
            ->whereIn('token_id', AppToken::query()->where('expires_at', '>', now())->select('id'))->oldest()->limit(20)->get()
            ->filter(fn (PushPhone $p): bool => $always || ! in_array($group, $p->off, true))->values();
    }

    private static function isNight(Country $country): bool
    {
        $now = now()->setTimezone($country->timezone)->format('H:i');

        return $now >= $country->quietFrom || $now < $country->quietUntil;
    }
}
