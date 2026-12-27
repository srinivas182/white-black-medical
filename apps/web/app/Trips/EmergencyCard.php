<?php

declare(strict_types=1);

namespace App\Trips;

use App\Identity\Person;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * What a patient wants a crew to read. Every word is written or chosen by the patient. Belongs to no centre.
 *
 * @phpstan-type Body array{allergies: list<string>, medicines: list<string>, illnesses: list<string>, more: string, contacts: list<array{name: string, who: string, phone: string}>, paper: bool}
 *
 * @property string $id
 * @property string $account_id
 * @property string $person_id
 * @property ?Body $body
 * @property ?string $fingerprint
 * @property ?string $code
 * @property ?Carbon $agreed_at
 * @property Carbon $updated_at
 * @property Person $person
 */
final class EmergencyCard extends Model
{
    use HasUuids;

    protected $fillable = ['account_id', 'person_id', 'body', 'fingerprint', 'code', 'agreed_at'];

    protected $attributes = ['body' => null, 'fingerprint' => null, 'code' => null, 'agreed_at' => null];

    protected function casts(): array
    {
        return ['body' => 'encrypted:array', 'code' => 'encrypted', 'agreed_at' => 'datetime'];
    }

    /** @return BelongsTo<Person, $this> */
    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public static function print(string $code): string
    {
        return hash_hmac('sha256', 'emergency:'.(preg_replace('/\D/', '', $code) ?? ''), config()->string('app.key'));
    }
}
