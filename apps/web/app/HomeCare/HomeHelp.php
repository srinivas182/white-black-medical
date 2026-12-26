<?php

declare(strict_types=1);

namespace App\HomeCare;

use App\Identity\Account;
use App\Identity\Person;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A patient, or who cares for the patient, gives a list to somebody who helps at home. It ends by itself.
 *
 * @property string $id
 * @property string $account_id
 * @property string $person_id
 * @property string $phone_index
 * @property array{name: string, phone: string} $helper
 * @property ?string $helper_id
 * @property array{name: string, phone: string} $call
 * @property string $starts_on
 * @property string $ends_on
 * @property string $state asked, on, refused or stopped
 * @property ?Carbon $stopped_at
 * @property ?string $stopped_by
 * @property ?string $looked_on
 * @property Person $person
 * @property Account $account
 */
final class HomeHelp extends Model
{
    use HasUuids;

    protected $fillable = ['account_id', 'person_id', 'phone_index', 'helper', 'helper_id', 'call', 'starts_on', 'ends_on', 'state', 'stopped_at', 'stopped_by', 'looked_on'];

    protected $attributes = ['helper_id' => null, 'state' => 'asked', 'stopped_at' => null, 'stopped_by' => null, 'looked_on' => null];

    protected function casts(): array
    {
        return ['helper' => 'encrypted:array', 'call' => 'encrypted:array', 'stopped_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return HasMany<HomeTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(HomeTask::class, 'help_id')->orderBy('created_at')->orderBy('id');
    }

    /** The state as it counts now. Nobody has to tidy up for it to end. */
    public function now(string $today): string
    {
        return in_array($this->state, ['asked', 'on'], true) && $today > $this->ends_on ? 'ended' : $this->state;
    }
}
