<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\MedicineCheck;
use App\Connections\OutsideAddress;
use App\Connections\SendFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** The open standard CDS Hooks 2.0, hook order-sign: https://cds-hooks.hl7.org. Not yet tried with a real service. */
final readonly class CdsHooks implements MedicineCheck
{
    public function __construct(private OutsideAddress $outside) {}

    public function check(array $keys, array $medicines, array $allergies, array $takes): array
    {
        // A new number each time, so the service cannot follow a patient.
        $who = (string) str()->uuid();
        $subject = ['reference' => "Patient/{$who}"];
        $drug = fn (string $type, string $words, array $more): array => ['resource' => ['resourceType' => $type, 'id' => (string) str()->uuid(), 'subject' => $subject, 'medicationCodeableConcept' => ['text' => $words], ...$more]];
        $bundle = fn (array $entries): array => ['resourceType' => 'Bundle', 'type' => 'collection', 'entry' => $entries];
        $answer = $this->ask($keys, 'post', "cds-services/{$this->name($keys)}", [
            'hook' => 'order-sign', 'hookInstance' => (string) str()->uuid(),
            'context' => ['userId' => 'Practitioner/none', 'patientId' => $who, 'draftOrders' => $bundle(array_map(fn (string $m): array => $drug('MedicationRequest', $m, ['status' => 'draft', 'intent' => 'order']), $medicines))],
            'prefetch' => [
                'allergies' => $bundle(array_map(fn (string $a): array => ['resource' => ['resourceType' => 'AllergyIntolerance', 'id' => (string) str()->uuid(), 'patient' => $subject, 'code' => ['text' => $a]]], $allergies)),
                'medications' => $bundle(array_map(fn (string $m): array => $drug('MedicationStatement', $m, ['status' => 'active']), $takes)),
            ],
        ]);
        $cards = $answer->json('cards');
        is_array($cards) || throw new SendFailed('The medicine check gave no answer that we can read.');
        $found = [];

        foreach (array_slice($cards, 0, 20) as $card) {
            $words = is_array($card) && is_string($card['summary'] ?? null) ? trim($card['summary']) : '';
            $words === '' || $found[] = ['stops' => ($card['indicator'] ?? 'info') !== 'info', 'words' => mb_substr($words, 0, 300), 'more' => is_string($card['detail'] ?? null) ? mb_substr(trim($card['detail']), 0, 1000) : null, 'from' => is_string($card['source']['label'] ?? null) ? mb_substr($card['source']['label'], 0, 100) : 'Medicine check'];
        }

        return $found;
    }

    public function test(array $keys): void
    {
        $all = $this->ask($keys, 'get', 'cds-services')->json('services');

        if (! is_array($all) || ! in_array($this->name($keys), array_column($all, 'id'), true)) {
            throw new SendFailed('The service answers, but it has no check with this name.');
        }
    }

    /**
     * @param  array<string, string>  $keys
     * @param  'get'|'post'  $way
     * @param  array<string, mixed>  $body
     */
    private function ask(array $keys, string $way, string $what, array $body = []): Response
    {
        [$url, $options] = $this->outside->check($keys['url']);

        try {
            $line = Http::timeout(8)->withOptions($options)->withoutRedirecting()->withToken($keys['token'])->acceptJson();
            $answer = $way === 'get' ? $line->get("{$url}/{$what}") : $line->post("{$url}/{$what}", $body);
        } catch (ConnectionException) {
            throw SendFailed::silent();
        }

        return $answer->successful() ? $answer : throw SendFailed::status($answer->status(), 'the question');
    }

    /** @param  array<string, string>  $keys */
    private function name(array $keys): string
    {
        return preg_match('/^[A-Za-z0-9._-]+$/', $keys['service']) === 1 ? $keys['service'] : throw new SendFailed('The name of the check can hold only letters, numbers, dots and lines.');
    }
}
