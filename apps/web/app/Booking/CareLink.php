<?php

declare(strict_types=1);

namespace App\Booking;

use App\Identity\Account;
use App\Identity\Person;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A person of an account and the file at one centre. A phone number alone never makes a link to a file that exists:
 * the patient starts an empty file, or types a code that the desk gives after looking at the ID.
 *
 * @property string $id
 * @property string $person_id
 * @property string $for_centre_id
 * @property string $patient_id
 * @property ?Carbon $checked_at
 * @property bool $sees_all The patient typed a code from the desk
 * @property Person $person
 */
final class CareLink extends Model
{
    use HasUuids;

    protected $fillable = ['person_id', 'for_centre_id', 'patient_id', 'checked_at', 'sees_all'];

    protected $attributes = ['checked_at' => null, 'sees_all' => false];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'sees_all' => 'boolean'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public static function mine(Account $account, string $id): self
    {
        return self::query()->with('person')->whereIn('person_id', $account->people()->select('id'))->findOrFail($id);
    }

    /**
     * May the account see visits that were booked at the desk? Only after the patient got a code in the hand, and only for yourself and your children.
     * That the desk has seen an ID is not enough: somebody else may have booked in this name.
     */
    public function seesAll(): bool
    {
        return $this->sees_all && ($this->person->relation === 'self' || ! $this->person->isAdult());
    }
}
