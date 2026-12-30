<?php

declare(strict_types=1);

namespace App\Sleep;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * What the hospital wrote: its questions before an anaesthesia, or its recovery score. Somebody else signs. A signed one is never changed.
 *
 * @phpstan-type Question array{key: string, words: string, look: ''|'yes'|'no'}
 * @phpstan-type ScorePart array{key: string, words: string, least: ?int, options: list<array{words: string, points: int}>}
 * @phpstan-type Look array{questions: list<Question>}
 * @phpstan-type Wake array{name: string, source: string, parts: list<ScorePart>, enough: int, times: int, again: int}
 *
 * @property string $id
 * @property 'look'|'wake' $kind
 * @property array<string, mixed> $body
 * @property string $made_by
 * @property ?string $signed_by
 * @property ?Carbon $signed_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class SleepRule extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'sleep_rules';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['kind', 'body', 'made_by', 'signed_by', 'signed_at', 'off_by', 'off_at'];

    protected $attributes = ['signed_by' => null, 'signed_at' => null, 'off_by' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['body' => 'array', 'signed_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @param  'look'|'wake'  $kind */
    public static function now(string $kind): ?self
    {
        return self::query()->where('kind', $kind)->whereNotNull('signed_at')->whereNull('off_at')->first();
    }

    /** @return list<Question> */
    public function questions(): array
    {
        /** @var Look $body */
        $body = $this->body;

        return $body['questions'];
    }

    /** @return Wake */
    public function wake(): array
    {
        /** @var Wake $body */
        $body = $this->body;

        return $body;
    }
}
