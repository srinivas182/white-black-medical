<?php

declare(strict_types=1);

namespace App\Exchange;

/**
 * Puts our data into the shapes of FHIR R4 (4.0.1). Plain functions, so an example and a real answer go the same way.
 * Our own words go out as text, with marks of our own. No code of ICD-10, SNOMED or LOINC stands here: we have no licence and would only guess.
 *
 * @phpstan-type Shape array<string, mixed>
 */
final readonly class FhirShapes
{
    private const string HL7 = 'http://terminology.hl7.org/CodeSystem';

    public function __construct(private string $home) {}

    /**
     * @param  array{first: string, last: string, sex: string, born: string, file: int, centre: string}  $p
     * @return Shape
     */
    public function patient(string $id, array $p): array
    {
        return [
            'resourceType' => 'Patient', 'id' => $id, 'identifier' => [['system' => "{$this->home}/file-number", 'value' => (string) $p['file'], 'assigner' => ['display' => $p['centre']]]], 'active' => true,
            'name' => [['use' => 'official', 'text' => "{$p['first']} {$p['last']}", 'family' => $p['last'], 'given' => [$p['first']]]],
            'gender' => in_array($p['sex'], ['female', 'male', 'other'], true) ? $p['sex'] : 'unknown', 'birthDate' => $p['born'], 'managingOrganization' => ['display' => $p['centre']],
        ];
    }

    /**
     * One moment of measuring. Blood pressure stays one thing with two parts.
     *
     * @param  array<string, int|float|string>  $values
     * @param  list<array{key: string, title: string, unit: string}>  $measures
     * @param  array<string, string>  $awake
     * @return list<Shape>
     */
    public function measured(string $id, string $patient, array $values, array $measures, array $awake, string $at, string $by): array
    {
        $base = fn (string $key, string $title): array => [
            'resourceType' => 'Observation', 'id' => "{$id}-{$key}", 'status' => 'final', 'category' => [$this->coded('observation-category', 'vital-signs', 'Vital Signs')], 'code' => $this->own('measure', $key, $title),
            'subject' => ['reference' => "Patient/{$patient}"], 'effectiveDateTime' => $at, 'performer' => [['display' => $by]],
        ];
        $found = [];
        $pressure = [];

        foreach ($measures as $m) {
            if (! isset($values[$m['key']]) || ! is_numeric($values[$m['key']])) {
                continue;
            }

            $quantity = ['value' => $values[$m['key']] + 0, 'unit' => $m['unit']];

            if (in_array($m['key'], ['systolic', 'diastolic'], true)) {
                $pressure[] = ['code' => $this->own('measure', $m['key'], $m['title']), 'valueQuantity' => $quantity];
            } else {
                $found[] = [...$base($m['key'], $m['title']), 'valueQuantity' => $quantity];
            }
        }

        $pressure === [] || array_unshift($found, [...$base('pressure', 'Blood pressure'), 'component' => $pressure]);
        $how = $awake[(string) ($values['awake'] ?? '')] ?? null;
        $how === null || $found[] = [...$base('awake', 'Awake'), 'valueString' => $how];

        return $found;
    }

    /**
     * @param  array{key: string, name: string, unit: string, kind: string, value: string, low: string, high: string, flag: string}  $v
     * @return Shape
     */
    public function result(string $id, string $patient, array $v, bool $corrected, string $at): array
    {
        $number = str_replace(',', '.', $v['value']);
        $range = array_filter(['low' => $this->quantity($v['low'], $v['unit']), 'high' => $this->quantity($v['high'], $v['unit'])]);

        return [
            'resourceType' => 'Observation', 'id' => $id, 'status' => $corrected ? 'corrected' : 'final', 'category' => [$this->coded('observation-category', 'laboratory', 'Laboratory')], 'code' => ['text' => $v['name']],
            'subject' => ['reference' => "Patient/{$patient}"], 'effectiveDateTime' => $at,
            ...($v['value'] === '' ? ['dataAbsentReason' => ['text' => 'No value was written down']] : (is_numeric($number) ? ['valueQuantity' => $this->quantity($number, $v['unit'])] : ['valueString' => $v['value']])),
            ...($range === [] ? [] : ['referenceRange' => [$range]]),
        ];
    }

    /**
     * @param  list<string>  $results
     * @return Shape
     */
    public function report(string $id, string $patient, string $test, array $results, ?string $words, bool $corrected, string $at): array
    {
        return [
            'resourceType' => 'DiagnosticReport', 'id' => $id, 'status' => $corrected ? 'corrected' : 'final', 'category' => [['text' => 'Laboratory']], 'code' => ['text' => $test], 'subject' => ['reference' => "Patient/{$patient}"],
            'effectiveDateTime' => $at, 'issued' => $at, 'result' => array_map(fn (string $r): array => ['reference' => "Observation/{$r}"], $results), ...($words === null || $words === '' ? [] : ['conclusion' => $words]),
        ];
    }

    /** @return Shape */
    public function allergy(string $id, string $patient, string $words, string $day, string $by): array
    {
        return [
            'resourceType' => 'AllergyIntolerance', 'id' => $id, 'clinicalStatus' => $this->coded('allergyintolerance-clinical', 'active', 'Active'), 'verificationStatus' => $this->coded('allergyintolerance-verification', 'unconfirmed', 'Unconfirmed'),
            'code' => ['text' => $words], 'patient' => ['reference' => "Patient/{$patient}"], 'recordedDate' => $day, 'recorder' => ['display' => $by], 'note' => [['text' => 'In the words of a prescription. It can name more than one, and nobody has tested it.']],
        ];
    }

    /** @return Shape */
    public function condition(string $id, string $patient, string $words, string $day, string $by): array
    {
        return [
            'resourceType' => 'Condition', 'id' => $id, 'category' => [$this->coded('condition-category', 'encounter-diagnosis', 'Encounter Diagnosis')], 'code' => ['text' => $words], 'subject' => ['reference' => "Patient/{$patient}"],
            'recordedDate' => $day, 'recorder' => ['display' => $by], 'note' => [['text' => 'Free words of the note of this day. It can also be a doubt.']],
        ];
    }

    /**
     * @param  array{name: string, strength: string, form: string, quantity: int, unit: string, how: string, times: int}  $item
     * @return Shape
     */
    public function medicine(string $id, string $patient, array $item, string $state, string $day, string $by): array
    {
        return [
            'resourceType' => 'MedicationRequest', 'id' => $id, 'status' => ['open' => 'active', 'part' => 'active', 'given' => 'completed', 'stopped' => 'stopped'][$state] ?? 'unknown', 'intent' => 'order',
            'medicationCodeableConcept' => ['text' => trim("{$item['name']} {$item['strength']} {$item['form']}")], 'subject' => ['reference' => "Patient/{$patient}"], 'authoredOn' => $day, 'requester' => ['display' => $by],
            'dosageInstruction' => [['text' => $item['how']]], 'dispenseRequest' => ['numberOfRepeatsAllowed' => max(0, $item['times'] - 1), 'quantity' => ['value' => $item['quantity'], 'unit' => $item['unit']]],
        ];
    }

    /**
     * @param  list<Shape>  $found
     * @return Shape
     */
    public function bundle(string $address, array $found, ?int $total, string $self, ?string $next): array
    {
        return [
            'resourceType' => 'Bundle', 'type' => 'searchset', ...($total === null ? [] : ['total' => $total]), 'link' => [['relation' => 'self', 'url' => $self], ...($next === null ? [] : [['relation' => 'next', 'url' => $next]])],
            ...($found === [] ? [] : ['entry' => array_map(fn (array $r): array => ['fullUrl' => "{$address}/{$r['resourceType']}/{$r['id']}", 'resource' => $r, 'search' => ['mode' => 'match']], $found)]),
        ];
    }

    /** @return Shape */
    public function problem(string $code, string $words): array
    {
        return ['resourceType' => 'OperationOutcome', 'issue' => [['severity' => 'error', 'code' => $code, 'diagnostics' => $words]]];
    }

    /** @return Shape What this address can do. Nothing about a patient, so everybody may read it */
    public function abilities(string $address, string $since): array
    {
        return [
            'resourceType' => 'CapabilityStatement', 'status' => 'draft', 'date' => $since, 'kind' => 'instance', 'software' => ['name' => 'Black and White Medicals'],
            'implementation' => ['description' => 'Reading only. Not tested with a real system yet.', 'url' => $address], 'fhirVersion' => '4.0.1', 'format' => ['application/fhir+json'],
            'rest' => [['mode' => 'server', 'security' => ['cors' => false, 'service' => [$this->coded('restful-security-service', 'SMART-on-FHIR', 'SMART-on-FHIR')], 'description' => 'Ask for a short key at /token first.',
                'extension' => [['url' => 'http://fhir-registry.smarthealthit.org/StructureDefinition/oauth-uris', 'extension' => [['url' => 'token', 'valueUri' => "{$address}/token"]]]]],
                'resource' => array_map(fn (string $type): array => ['type' => $type, 'interaction' => [['code' => 'read'], ['code' => 'search-type']], 'searchParam' => array_map(fn (string $n): array => ['name' => $n, 'type' => $n === 'patient' ? 'reference' : 'token'], $type === 'Patient' ? ['_id'] : ($type === 'Observation' ? ['patient', 'category'] : ['patient']))], array_keys(ExchangeRules::TYPES))]],
        ];
    }

    /** @return ?array{value: int|float, unit?: string} */
    private function quantity(string $value, string $unit): ?array
    {
        $value = str_replace(',', '.', $value);

        return is_numeric($value) ? ['value' => $value + 0, ...($unit === '' ? [] : ['unit' => $unit])] : null;
    }

    /** @return Shape A mark of the standard itself */
    private function coded(string $list, string $code, string $words): array
    {
        return ['coding' => [['system' => self::HL7."/{$list}", 'code' => $code, 'display' => $words]]];
    }

    /** @return Shape A mark of our own, and our words */
    private function own(string $list, string $code, string $words): array
    {
        return ['coding' => [['system' => "{$this->home}/{$list}", 'code' => $code, 'display' => $words]], 'text' => $words];
    }
}
