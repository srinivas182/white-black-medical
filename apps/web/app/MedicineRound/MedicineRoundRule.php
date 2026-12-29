<?php

declare(strict_types=1);

namespace App\MedicineRound;

use App\StayMedicines\StayMedicine;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * When is a medicine late, and which ones need two people? The hospital writes it, a second person signs it. No number comes from us.
 *
 * @property string $id
 * @property string $key
 * @property string $made_by
 * @property string $source
 * @property ?int $early
 * @property ?int $late
 * @property ?int $missed
 * @property list<string> $schedules
 * @property list<string> $words
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?string $off_by
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class MedicineRoundRule extends Model
{
    use BelongsToCentre, HasUuids;

    public const ?string UPDATED_AT = null;

    protected $fillable = ['key', 'made_by', 'source', 'early', 'late', 'missed', 'schedules', 'words', 'signed_by', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['early' => null, 'late' => null, 'missed' => null, 'signed_by' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['early' => 'integer', 'late' => 'integer', 'missed' => 'integer', 'schedules' => 'array', 'words' => 'array', 'signed_at' => 'datetime', 'off_at' => 'datetime'];
    }

    public static function signed(): ?self
    {
        return self::query()->whereNotNull('signed_at')->whereNull('off_at')->first();
    }

    public function wantsTwo(StayMedicine $m): bool
    {
        $name = mb_strtolower($m->details['name']);

        return in_array($m->details['schedule'], $this->schedules, true) || array_any($this->words, fn (string $w): bool => str_contains($name, mb_strtolower($w)));
    }
}
