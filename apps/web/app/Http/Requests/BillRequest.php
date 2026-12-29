<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Access\RoleBook;
use App\Bills\BillDraft;
use App\Centres\StaffMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class BillRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'key' => ['required', 'uuid'],
            'payer' => ['required', Rule::in(['cash', 'medical_aid'])],
            'doctor' => ['nullable', 'uuid'],
            'lines' => ['required', 'array', 'min:1', 'max:40'],
            'lines.*.service' => ['required', 'uuid', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'visit' => ['nullable', 'uuid'],
            'after' => ['nullable', 'uuid'],
            'discount' => ['nullable', 'string', 'max:20'],
            'reason' => ['nullable', 'string', 'max:200'],
            'bill_to' => ['nullable', 'string', 'max:300'],
            'expected' => ['required', 'integer', 'min:0'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['lines.*' => 'Choose at least one service.', 'payer.*' => 'Choose who pays.', 'reason.*' => 'Keep the reason under 200 letters.'];
    }

    /** @return list<callable(Validator): void> */
    public function after(RoleBook $roles): array
    {
        return [function (Validator $v) use ($roles): void {
            $doctor = $this->input('doctor');

            if ($v->errors()->isEmpty() && is_string($doctor) && array_intersect(StaffMember::query()->find($doctor)->roles ?? [], $roles->roleKeysIn('care-team')) === []) {
                $v->errors()->add('doctor', 'Choose a person of the care team.');
            }
        }];
    }

    public function draft(string $patient): BillDraft
    {
        return new BillDraft(
            patient: $patient,
            payer: $this->string('payer')->toString(),
            doctor: $this->filled('doctor') ? $this->string('doctor')->toString() : null,
            lines: array_values(array_map(fn (array $l): array => ['service' => (string) $l['service'], 'quantity' => (int) $l['quantity']], $this->array('lines'))),
            discount: $this->string('discount')->trim()->toString(),
            reason: $this->string('reason')->squish()->toString(),
            billTo: $this->string('bill_to')->trim()->toString(),
            expected: $this->integer('expected'),
            key: $this->string('key')->toString(),
            visit: $this->filled('visit') ? $this->string('visit')->toString() : null,
            after: $this->filled('after') ? $this->string('after')->toString() : null,
        );
    }
}
