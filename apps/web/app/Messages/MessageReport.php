<?php

declare(strict_types=1);

namespace App\Messages;

use App\Country\Country;
use App\Identity\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/** The outbox of HQ or of the current centre. */
final readonly class MessageReport
{
    public const array WAYS = ['push' => 'Notification', 'whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'email' => 'Email'];

    public function __construct(private Templates $templates) {}

    /**
     * @param  Builder<CentreMessage>|Builder<HqMessage>  $query
     * @return array<string, mixed>
     */
    public function overview(Builder $query): array
    {
        $first = Carbon::now(Country::zone())->startOfDay()->subDays(6);
        $states = (clone $query)->toBase()->where('created_at', '>=', $first)->selectRaw('state, count(*) as n')->groupBy('state')->pluck('n', 'state');
        $ways = (clone $query)->toBase()->where('created_at', '>=', $first)->whereNotNull('way')->selectRaw('way, count(*) as n')->groupBy('way')->pluck('n', 'way');
        $days = (clone $query)->toBase()->where('created_at', '>=', $first)->selectRaw('(created_at at time zone ?)::date as day, count(*) as n', [Country::zone()])->groupBy('day')->pluck('n', 'day');
        $labels = $values = [];

        for ($i = 0; $i < 7; $i++) {
            $labels[] = $first->copy()->addDays($i)->format('D');
            $values[] = (int) ($days[$first->copy()->addDays($i)->toDateString()] ?? 0);
        }

        return [
            'messages' => (clone $query)->latest()->latest('id')->limit(50)->get()->map($this->line(...))->all(),
            'numbers' => [
                'sent' => (int) ($states['sent'] ?? 0) + (int) ($states['delivered'] ?? 0), 'waiting' => (int) ($states['waiting'] ?? 0),
                'failed' => (int) ($states['failed'] ?? 0), 'test' => (int) ($states['test'] ?? 0),
            ],
            'ways' => array_map(fn (string $key, string $name): array => ['name' => $name, 'value' => (int) ($ways[$key] ?? 0)], array_keys(self::WAYS), self::WAYS),
            'days' => ['labels' => $labels, 'values' => $values],
        ];
    }

    /** @return array<string, mixed> A code belongs to who got it: the team sees that there was one, not which. */
    public function line(Message $m): array
    {
        return [
            'id' => $m->id, 'title' => $this->templates->get($m->template)['title'], 'to' => Phone::from($m->phone, config()->string('platform.country'))->masked(),
            'text' => $m->values === null ? null : $this->text($m, $m->values),
            'way' => $m->way === null ? null : self::WAYS[$m->way], 'state' => $m->state, 'reason' => $m->reason, 'at' => $m->created_at->setTimezone(Country::zone())->format('j M, H:i'),
        ];
    }

    /**
     * An old message whose text has got a new blank since then. One line that cannot be shown must not close the whole page.
     *
     * @param  array<string, string>  $values
     */
    private function text(Message $m, array $values): string
    {
        try {
            return $this->templates->letter($m->template, isset($values['code']) ? [...$values, 'code' => '••••••'] : $values, $m->phone, own: $m->way === 'whatsapp' ? null : $m->ownText())->text();
        } catch (InvalidArgumentException) {
            return 'This old message cannot be shown any more.';
        }
    }
}
