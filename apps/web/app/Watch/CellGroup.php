<?php

declare(strict_types=1);

namespace App\Watch;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * This cell is only for one group of centres, for example a group of hospitals. The newest line counts.
 *
 * @property int $id
 * @property string $cell
 * @property ?string $name Null: for everybody
 * @property string $words
 * @property string $by
 * @property Carbon $created_at
 */
final class CellGroup extends Model
{
    public const ?string UPDATED_AT = null;

    protected $fillable = ['cell', 'name', 'words', 'by'];

    public static function own(): ?string
    {
        return self::query()->where('cell', config()->string('platform.cell'))->orderByDesc('id')->first()?->name;
    }
}
