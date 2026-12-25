<?php

declare(strict_types=1);

namespace App\Prices;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Something a centre does for a patient, for example a visit or a dressing.
 *
 * @property string $id
 * @property string $name
 * @property string $kind
 * @property int $minutes
 * @property string $vat_kind standard, zero or exempt
 * @property bool $offered
 * @property bool $online Patients may book it themselves
 * @property ?list<string> $ways Of an online visit: video, voice, chat. Null: all
 */
final class Service extends Model
{
    use BelongsToCentre, HasUuids;

    public const array KINDS = ['visit', 'video', 'treatment', 'test', 'paper'];

    public const array VAT_KINDS = ['standard', 'zero', 'exempt'];

    protected $fillable = ['name', 'kind', 'minutes', 'vat_kind', 'offered', 'online', 'ways'];

    protected $attributes = ['offered' => true, 'online' => false, 'ways' => null];

    protected function casts(): array
    {
        return ['offered' => 'boolean', 'online' => 'boolean', 'minutes' => 'integer', 'ways' => 'array'];
    }
}
