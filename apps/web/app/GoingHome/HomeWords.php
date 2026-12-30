<?php

declare(strict_types=1);

namespace App\GoingHome;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The same lines in another language, of a sheet or of one page. Shown only after somebody else who speaks it has compared both.
 *
 * @property string $id
 * @property ?string $sheet_id
 * @property ?string $paper_id
 * @property string $lang
 * @property array{en: array<string, string>, words: array<string, string>} $body The English that was in front of the writer, and the same in the language
 * @property string $made_by
 * @property ?string $checked_by
 * @property ?Carbon $checked_at
 * @property ?Carbon $off_at
 * @property Carbon $created_at
 */
final class HomeWords extends Model
{
    use BelongsToCentre, HasUuids;

    protected $table = 'home_words';

    public const ?string UPDATED_AT = null;

    protected $fillable = ['sheet_id', 'paper_id', 'lang', 'body', 'made_by', 'checked_by', 'checked_at', 'off_at'];

    protected $attributes = ['sheet_id' => null, 'paper_id' => null, 'checked_by' => null, 'checked_at' => null, 'off_at' => null];

    protected function casts(): array
    {
        return ['body' => LockedByCentre::class, 'checked_at' => 'datetime', 'off_at' => 'datetime', 'created_at' => 'datetime'];
    }
}
