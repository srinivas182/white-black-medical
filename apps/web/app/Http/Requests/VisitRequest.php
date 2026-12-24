<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Diary\BookingWish;
use App\Diary\Visit;
use Illuminate\Foundation\Http\FormRequest;

final class VisitRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'key' => [$this->isMethod('post') ? 'required' : 'nullable', 'uuid'],
            'service' => ['required', 'uuid'], 'person' => ['required', 'uuid'], 'day' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'],
            'room' => ['nullable', 'uuid'], 'reason' => ['nullable', 'string', 'max:300'],
            'why' => [$this->isMethod('put') ? 'required' : 'nullable', 'string', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['service.*' => 'Choose a service.', 'person.*' => 'Choose a time.', 'day.*' => 'Choose a day.', 'time.*' => 'Choose a time.', 'room.*' => 'Choose a room from the list.', 'reason.*' => 'Keep it under 300 letters.', 'why.*' => 'Type why the visit is moved.'];
    }

    /** A room or reason that is not sent stays as it was. */
    public function wish(?Visit $before = null): BookingWish
    {
        return new BookingWish(
            service: $this->string('service')->toString(), person: $this->string('person')->toString(), day: $this->string('day')->toString(), time: $this->string('time')->toString(),
            room: $this->has('room') ? ($this->filled('room') ? $this->string('room')->toString() : null) : $before?->room_id,
            reason: $this->has('reason') ? $this->string('reason')->squish()->toString() : (string) $before?->reason,
        );
    }
}
