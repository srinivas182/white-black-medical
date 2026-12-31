<?php

declare(strict_types=1);

namespace App\Library;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Something that a centre lends to all others. What was sent never changes: a better one is sent anew.
 *
 * @property string $id
 * @property string $country
 * @property string $kind way, list, report or lesson
 * @property string $title
 * @property string $about
 * @property array<string, mixed> $body
 * @property string $from_centre_id Only HQ sees it
 * @property Carbon $created_at
 * @property ?bool $medical
 * @property ?string $read_id
 * @property ?string $read_by
 * @property ?Carbon $read_at
 * @property ?string $doctor
 * @property ?string $doctor_number
 * @property ?string $doctor_on
 * @property ?string $second_by
 * @property ?Carbon $out_at
 * @property ?Carbon $off_at
 * @property ?string $off_by
 * @property ?string $off_why
 */
final class LibraryItem extends Model
{
    use HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['country', 'kind', 'title', 'about', 'body', 'from_centre_id', 'medical', 'read_id', 'read_by', 'read_at', 'doctor', 'doctor_number', 'doctor_on', 'second_id', 'second_by', 'out_at', 'off_at', 'off_by', 'off_why'];

    protected $attributes = ['medical' => null, 'read_id' => null, 'read_by' => null, 'read_at' => null, 'doctor' => null, 'doctor_number' => null, 'doctor_on' => null, 'second_by' => null, 'out_at' => null, 'off_at' => null, 'off_by' => null, 'off_why' => null];

    /** @return 'waits'|'doctor'|'out'|'no'|'off' */
    public function state(): string
    {
        return match (true) {
            $this->off_at !== null => $this->out_at === null ? 'no' : 'off', $this->out_at !== null => 'out', $this->read_at !== null => 'doctor', default => 'waits'
        };
    }

    protected function casts(): array
    {
        return ['body' => 'array', 'medical' => 'boolean', 'created_at' => 'datetime', 'read_at' => 'datetime', 'out_at' => 'datetime', 'off_at' => 'datetime'];
    }
}
