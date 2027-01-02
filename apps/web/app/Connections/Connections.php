<?php

declare(strict_types=1);

namespace App\Connections;

use App\Country\Country;
use App\Messages\Letter;
use App\Packages\Modules;
use App\Refusal;
use App\Start\PracticeGate;
use App\Tenancy\CentreContext;

/** Finds, saves and tests connections: those of HQ, or those of the current centre. */
final readonly class Connections
{
    public function __construct(private Catalogue $catalogue, private CentreContext $context, private Modules $modules) {}

    /** The own connection of the centre comes first. After that the one HQ shares. */
    public function ready(string $kind, bool $ofHq = false): ?Connection
    {
        if ($ofHq || $this->context->currentCentreId() === null) {
            return HqConnection::query()->where(['kind' => $kind, 'active' => true])->first();
        }

        // From practice nothing goes out, also not through the shared connection of HQ.
        if (app(PracticeGate::class)->isHere()) {
            return null;
        }

        return CentreConnection::query()->where(['kind' => $kind, 'active' => true])->first()
            ?? HqConnection::query()->where(['kind' => $kind, 'active' => true, 'shared' => true])->first();
    }

    /** Online payment: only the own account of the centre, and only after a test that worked. */
    public function forPayments(): ?CentreConnection
    {
        return $this->context->currentCentreId() === null || ! $this->modules->open('online') ? null : CentreConnection::query()->where(['kind' => 'online', 'active' => true, 'test_ok' => true])->first();
    }

    /** Calls go only through a service that has passed its test. */
    public function forCalls(): ?Connection
    {
        return $this->proven('call');
    }

    /** Signatures and medicine warnings too: a service that only seems to work is worse than none. */
    public function proven(string $kind): ?Connection
    {
        $found = $this->ready($kind);

        return $found?->test_ok === true ? $found : null;
    }

    /** @param  array<string, mixed>  $typed  An empty secret keeps the old one. */
    public function save(string $kind, string $service, array $typed): Connection
    {
        $values = ['service' => $service, 'keys' => $this->keys($kind, $service, $typed), 'active' => true, 'tested_at' => null, 'test_ok' => null, 'test_note' => null];

        return $this->context->currentCentreId() === null
            ? HqConnection::query()->updateOrCreate(['kind' => $kind], $values)
            : CentreConnection::query()->updateOrCreate(['kind' => $kind], $values);
    }

    /**
     * Would this send the money of patients to another account? Another service or another secret can.
     *
     * @param  array<string, mixed>  $typed
     */
    public function movesMoney(string $kind, string $service, array $typed): bool
    {
        if ($kind !== 'online') {
            return false;
        }

        $secrets = array_filter($this->catalogue->offer($kind, $service)['fields'], fn (array $f): bool => $f['secret'] && trim((string) ($typed[$f['key']] ?? '')) !== '');

        return $this->own($kind)?->service !== $service || $secrets !== [];
    }

    /**
     * What was typed, with the kept secrets filled in.
     *
     * @param  array<string, mixed>  $typed
     * @return array<string, string>
     */
    public function keys(string $kind, string $service, array $typed): array
    {
        $offer = $this->catalogue->offer($kind, $service);
        $old = $this->own($kind);
        $keep = $old?->service === $service ? $old->keys : [];
        $keys = [];

        foreach ($offer['fields'] as $field) {
            $value = trim((string) ($typed[$field['key']] ?? ''));
            $keys[$field['key']] = $value !== '' ? $value : ($field['secret'] ? ($keep[$field['key']] ?? '') : '');

            if ($keys[$field['key']] === '' && ! ($field['optional'] ?? false)) {
                throw new Refusal("Fill in: {$field['label']}.");
            }
        }

        return $keys;
    }

    public function own(string $kind): ?Connection
    {
        return ($this->context->currentCentreId() === null ? HqConnection::query() : CentreConnection::query())->where('kind', $kind)->first();
    }

    public function test(Connection $connection, ?Letter $letter): bool
    {
        try {
            // Without a letter it is only a question to the service. No money moves, and nobody is called.
            match (true) {
                $connection->kind === 'call' => $this->catalogue->calls($connection->service)->test($connection->keys),
                $connection->kind === 'sign' => $this->catalogue->signatures($connection->service)->test($connection->keys),
                $connection->kind === 'medicines' => $this->catalogue->checks($connection->service)->test($connection->keys),
                // Asks nothing about a patient.
                $connection->kind === 'claims' => $this->catalogue->claims($connection->service)->test($connection->keys),
                $connection->kind === 'viewer' => $this->catalogue->viewers($connection->service)->test($connection->keys),
                $connection->kind === 'phone' => $this->catalogue->phones($connection->service)->test($connection->keys),
                $connection->kind === 'notes' => $this->catalogue->notes($connection->service)->test($connection->keys),
                // One short word, nothing of ours.
                $connection->kind === 'site' => $this->catalogue->helpers($connection->service)->test($connection->keys),
                // Asks after a number that does not exist. Only the key is tested, nobody gets anything.
                $connection->kind === 'push' => $this->catalogue->push($connection->service)->receipts($connection->keys, ['00000000-0000-0000-0000-000000000000']),
                $letter === null => $this->catalogue->payments($connection->service)->test($connection->keys),
                default => $this->catalogue->service($connection->service)->send($connection->keys, $letter),
            };
            $connection->update(['tested_at' => now(), 'test_ok' => true, 'test_note' => null]);

            return true;
        } catch (SendFailed $failed) {
            $connection->update(['tested_at' => now(), 'test_ok' => false, 'test_note' => $failed->getMessage()]);

            return false;
        }
    }

    /**
     * For the screen. Secrets are never in it, only if there is one.
     *
     * @return list<array<string, mixed>>
     */
    public function overview(): array
    {
        return array_map(function (array $kind): array {
            $c = $this->own($kind['kind']);
            $offer = $c === null ? null : $this->catalogue->offer($c->kind, $c->service);

            return [...$kind, 'closed' => $kind['kind'] === 'online' && ! $this->modules->open('online'), 'shared' => $c === null && $this->ready($kind['kind']) !== null, 'connected' => $offer === null ? null : [
                'service' => $c->service, 'title' => $offer['title'], 'active' => $c->active, 'shares' => $c instanceof HqConnection && $c->shared,
                'values' => collect($offer['fields'])->mapWithKeys(fn (array $f): array => [$f['key'] => $f['secret'] ? '' : ($c->keys[$f['key']] ?? '')])->all(),
                'testedAt' => $c->tested_at?->setTimezone(Country::zone())->format('j M, H:i'), 'testOk' => $c->test_ok, 'testNote' => $c->test_note,
                'practice' => $c->kind === 'online' && $this->catalogue->payments($c->service)->isPractice($c->keys),
                'hook' => $c->kind === 'phone' ? ['address' => route('hooks.calls', ['centre' => $this->context->requireCentreId(), 'hook' => $c->id]), 'word' => null] : ($c->kind === 'online' ? ['address' => route('hooks.payments', ['centre' => $this->context->requireCentreId(), 'hook' => $c->id]), 'word' => null] : ($c->kind === 'whatsapp' ? ['address' => route('hooks.whatsapp', ['place' => $this->context->currentCentreId() ?? 'hq', 'hook' => $c->id]), 'word' => $c->id] : null)),
            ]];
        }, $this->catalogue->kinds($this->context->currentCentreId() === null));
    }
}
