<?php

declare(strict_types=1);

namespace App\Identity;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * One phone number is one sign-in. Several people (a family) can be under it.
 *
 * @property string $id
 * @property string $phone
 * @property ?string $authenticator_secret
 * @property ?Carbon $authenticator_confirmed_at
 * @property ?int $authenticator_last_step
 * @property ?list<string> $recovery_codes
 * @property ?Carbon $verified_at
 * @property int $session_round
 * @property ?Carbon $new_owner_asked_at
 * @property ?Carbon $parked_at
 * @property ?string $language Of the pages for patients. Null: English
 * @property ?Carbon $leave_on Deleted by the person. Erased after this time
 */
final class Account extends Model implements AuthenticatableContract
{
    /** @use HasApiTokens<AppToken> */
    use Authenticatable, HasApiTokens, HasUuids;

    protected $fillable = ['phone_index', 'phone', 'verified_at', 'new_owner_asked_at'];

    protected $attributes = ['session_round' => 1, 'new_owner_asked_at' => null, 'parked_at' => null, 'leave_on' => null, 'language' => null];

    protected $hidden = ['phone_index', 'phone', 'authenticator_secret', 'recovery_codes', 'remember_token'];

    protected function casts(): array
    {
        return [
            'phone' => 'encrypted',
            'authenticator_secret' => 'encrypted',
            'authenticator_confirmed_at' => 'datetime',
            'recovery_codes' => 'encrypted:array',
            'verified_at' => 'datetime',
            'new_owner_asked_at' => 'datetime',
            'parked_at' => 'datetime',
            'leave_on' => 'datetime',
        ];
    }

    /** There are no passwords. The framework asks for one when it opens a session. */
    public function getAuthPassword(): string
    {
        return '';
    }

    /** The account of a number, made on first use. It opens only after a code sent to that number. */
    public static function forPhone(Phone $phone): self
    {
        return self::query()->createOrFirst(['phone_index' => $phone->index()], ['phone' => (string) $phone]);
    }

    /** @return HasMany<Person, $this> */
    public function people(): HasMany
    {
        return $this->hasMany(Person::class);
    }

    /** @return HasOne<HqMember, $this> */
    public function hqMember(): HasOne
    {
        return $this->hasOne(HqMember::class);
    }
}
