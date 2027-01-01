<?php

declare(strict_types=1);

namespace App\Messages;

use App\Connections\Catalogue;
use App\Connections\Connections;
use App\Connections\SendFailed;
use App\Country\Country;
use App\Identity\Email;
use App\Identity\Phone;
use App\Patients\Deaths;
use App\Patients\Patient;
use App\Push\PushDesk;
use App\Push\PushRules;
use App\Refusal;
use App\Start\PracticeGate;
use App\Tenancy\CentreContext;
use App\Watch\MinuteBook;
use App\Words\Languages;
use Illuminate\Support\Carbon;

/** Everything that is sent to a person goes through here. */
final readonly class Messenger
{
    private const int TRIES = 3;

    public function __construct(private Templates $templates, private Connections $connections, private Catalogue $catalogue, private CentreContext $context, private PushDesk $push, private PushRules $pushRules, private Languages $languages) {}

    /** @param  array<string, string>  $values */
    public function toStaff(string $template, array $values, string $phone): Message
    {
        return $this->put(new CentreMessage, $template, $values, $phone);
    }

    /** @param  array<string, string>  $values */
    public function toPatient(string $template, array $values, Patient $patient): Message
    {
        // Before anything else: also a bill, also when somebody pressed a button.
        Deaths::has($patient->id) && throw new Refusal(Deaths::STOPS);

        if ($patient->phone === null) {
            throw new Refusal("{$patient->first_name} has no phone number in the file.");
        }

        if ($patient->messages === 'stop') {
            throw new Refusal("{$patient->first_name} asked us to send no messages.");
        }

        // A bill at the desk is asked for. A reminder or news needs a yes in the file.
        if (in_array($this->templates->get($template)['kind'], ['reminder', 'news'], true) && $patient->messages !== 'yes') {
            throw new Refusal("{$patient->first_name} has not said yes to reminders.");
        }

        $own = MessageText::query()->where('template', $template)->value('text');

        // The own words of a centre win. A centre writes them for its own patients.
        $own = is_string($own) ? $own : $this->languages->letter($this->templates->get($template)['text'], $patient->phone);

        return $this->put(new CentreMessage(['patient_id' => $patient->id, 'own_text' => $own]), $template, $values, $patient->phone);
    }

    /** @param  array<string, string>  $values */
    public function fromHq(string $template, array $values, string $phone, string $about): Message
    {
        return $this->put(new HqMessage(['about' => $about]), $template, $values, $phone);
    }

    /**
     * Without the queue, because an alarm also has to go out when the workers stand still.
     *
     * @param  array<string, string>  $values
     */
    public function fromHqNow(string $template, array $values, string $phone, string $about): Message
    {
        $message = $this->put(new HqMessage(['about' => $about]), $template, $values, $phone, queued: false);
        $message->state === 'waiting' && $this->deliver($message);

        return $message;
    }

    /** Sent while the person waits. The code itself is never kept. Returns false when no service is connected. */
    public function code(Phone $phone, string $code, ?string $lang = null): bool
    {
        $letter = $this->templates->letter('sign_in_code', ['code' => $code], (string) $phone, own: $this->languages->letter($this->templates->get('sign_in_code')['text'], (string) $phone, $lang));
        $words = null;

        foreach ($this->templates->get('sign_in_code')['ways'] as $way) {
            $connection = $this->connections->ready($way);

            if ($connection === null) {
                continue;
            }

            try {
                $id = $this->catalogue->service($connection->service)->send($connection->keys, $letter);
                HqMessage::create(['template' => 'sign_in_code', 'phone' => (string) $phone, 'ways' => [], 'way' => $way, 'state' => 'sent', 'tries' => 1, 'service_id' => $id ?: null, 'sent_at' => now()]);
                app(MinuteBook::class)->message(true);

                return true;
            } catch (SendFailed $failed) {
                $words = $failed->getMessage();
            }
        }

        if ($words === null) {
            return false;
        }

        HqMessage::create(['template' => 'sign_in_code', 'phone' => (string) $phone, 'ways' => [], 'state' => 'failed', 'reason' => $words, 'tries' => 1]);
        app(MinuteBook::class)->message(false);

        throw new Refusal('We could not send the code now. Try again in a few minutes.');
    }

    /** A sign-in code by email. Called after the answer went out, so a failure is written down and nobody waits for it. */
    public function codeByEmail(Email $email, string $code, ?string $lang = null): bool
    {
        $connection = $this->connections->ready('email');

        if ($connection === null) {
            return false;
        }

        try {
            $this->catalogue->service($connection->service)->send($connection->keys, $this->templates->letter('sign_in_code', ['code' => $code], '', (string) $email, own: $this->languages->letter($this->templates->get('sign_in_code')['text'], '', $lang ?? 'en')));
            app(MinuteBook::class)->message(true);

            return true;
        } catch (SendFailed) {
            app(MinuteBook::class)->message(false);

            return false;
        }
    }

    /**
     * For the second site, whose database cannot be written: sent at once, and nobody finds it in a list later.
     *
     * @param  array<string, string>  $values
     */
    public function withoutBook(string $template, array $values, string $phone): bool
    {
        $letter = $this->templates->letter($template, $values, $phone);

        foreach ($this->templates->get($template)['ways'] as $way) {
            $connection = $this->connections->ready($way, true);

            try {
                if ($connection !== null) {
                    $this->catalogue->service($connection->service)->send($connection->keys, $letter);

                    return true;
                }
            } catch (SendFailed) {
                continue;
            }
        }

        return false;
    }

    /** Called by the queue. Tries each way until one takes the message. */
    public function deliver(Message $message): void
    {
        // It was written before we knew.
        if ($message instanceof CentreMessage && $message->patient_id !== null && Deaths::has($message->patient_id)) {
            $message->update(['state' => 'failed', 'reason' => 'This person has died. It was not sent.']);

            return;
        }

        // WhatsApp takes only the blanks from it: the words stand at Meta.
        $letter = $this->templates->letter($message->template, $message->values ?? [], $message->phone, own: $message->ownText());
        $ways = $message->ways;
        $later = [];
        $words = 'No service is connected.';

        while ($ways !== []) {
            $way = array_shift($ways);

            if ($way === 'push') {
                try {
                    if ($this->push->send($message, $this->place($message))) {
                        $message->update(['state' => 'sent', 'way' => 'push', 'ways' => $ways, 'reason' => null, 'tries' => $message->tries + 1, 'sent_at' => now()]);

                        return;
                    }

                    $words = 'No phone took it.';
                } catch (SendFailed $failed) {
                    $words = $failed->getMessage();
                }

                continue;
            }

            $connection = $this->connections->ready($way, $message instanceof HqMessage);

            if ($connection === null) {
                continue;
            }

            try {
                $id = $this->catalogue->service($connection->service)->send($connection->keys, $letter);
                // The other ways stay open: WhatsApp can say hours later that it did not arrive.
                $message->update(['state' => 'sent', 'way' => $way, 'ways' => $ways, 'reason' => null, 'tries' => $message->tries + 1, 'service_id' => $id ?: null, 'sent_at' => now()]);
                app(MinuteBook::class)->message(true);

                return;
            } catch (SendFailed $failed) {
                $words = $failed->getMessage();
                $failed->later && $later[] = $way;
            }
        }

        // The SMS went out next to it. A phone without the app is no failure that somebody has to look at.
        if ($message->ways === ['push']) {
            $message->delete();

            return;
        }

        app(MinuteBook::class)->message(false);
        $again = $later !== [] && $message->tries + 1 < self::TRIES;
        $message->update(['state' => $again ? 'waiting' : 'failed', 'ways' => $again ? $later : [], 'reason' => $words, 'tries' => $message->tries + 1]);

        if ($again) {
            SendMessage::dispatch($this->place($message), $message->id)->delay(now()->addSeconds(30 * 2 ** $message->tries))->afterCommit();
        }
    }

    /** The service tells later what became of a message. */
    public function report(Message $message, bool $arrived): void
    {
        if ($arrived) {
            $message->update(['state' => 'delivered']);

            return;
        }

        if ($message->way === 'push' && $message->ways === []) {
            $message->delete();

            return;
        }

        if ($message->state !== 'sent') {
            return;
        }

        $message->update(['state' => $message->ways === [] ? 'failed' : 'waiting', 'reason' => 'It did not arrive by '.(MessageReport::WAYS[(string) $message->way] ?? $message->way).'.']);

        if ($message->ways !== []) {
            SendMessage::dispatch($this->place($message), $message->id)->afterCommit();
        }
    }

    /** Reminders and news wait until the morning. */
    public static function after(string $kind, Carbon $now, Country $country): ?Carbon
    {
        if (! in_array($kind, ['reminder', 'news'], true)) {
            return null;
        }

        $here = $now->copy()->setTimezone($country->timezone);
        $morning = $here->copy()->setTimeFromTimeString($country->quietUntil);

        return match (true) {
            $here->lt($morning) => $morning,
            $here->gte($here->copy()->setTimeFromTimeString($country->quietFrom)) => $morning->addDay(),
            default => null,
        };
    }

    /** A message of HQ stays one, also when a centre is open while it is written. */
    private function place(Message $message): ?string
    {
        return $message instanceof HqMessage ? null : $this->context->currentCentreId();
    }

    /**
     * @param  array<string, string>  $values
     * @param  ?list<string>  $only  These ways, and no others
     */
    private function put(Message $message, string $template, array $values, string $phone, ?array $only = null, bool $queued = true): Message
    {
        $info = $this->templates->get($template);
        $this->templates->letter($template, $values, $phone, own: $message->ownText());
        // HQ can write to somebody while a centre is open. It stays a message of HQ, with the connection of HQ.
        $ofHq = $message instanceof HqMessage;
        $practice = ! $ofHq && app(PracticeGate::class)->isHere();
        $push = $only === null && ! $practice && $this->push->fits($template, $phone);
        $also = $push && $this->pushRules->also($template);
        $twin = $also ? $message->replicate() : null;
        // In place of an SMS. If no phone takes it, or the receipt says so later, the other ways follow.
        $ways = $only ?? [...($push && ! $also ? ['push'] : []), ...$info['ways']];
        $connected = array_filter($ways, fn (string $way): bool => $way === 'push' || $this->connections->ready($way, $ofHq) !== null) !== [];
        $after = self::after($info['kind'], now(), Country::of(config()->string('platform.country')));
        $message->fill([
            'template' => $template, 'phone' => $phone, 'values' => $values, 'ways' => $ways, 'send_after' => $after,
            'state' => $practice ? 'test' : ($connected ? 'waiting' : (config()->boolean('platform.demo') && ! app()->isProduction() ? 'test' : 'failed')),
            'reason' => $practice ? 'Practice. Nothing is sent.' : ($connected ? null : 'No service is connected.'),
        ])->save();

        if ($connected && ! $practice && $queued) {
            SendMessage::dispatch($this->place($message), $message->id)->delay($after)->afterCommit();
        }

        $twin === null || $this->put($twin, $template, $values, $phone, ['push']);

        return $message;
    }
}
