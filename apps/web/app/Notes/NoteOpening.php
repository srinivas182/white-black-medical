<?php

declare(strict_types=1);

namespace App\Notes;

use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Model;

/**
 * The writer lets the patient read a whole note, or closes it again. The newest line counts.
 *
 * @property int $id
 * @property string $note_id
 * @property bool $open
 */
final class NoteOpening extends Model
{
    use BelongsToCentre;

    public const null UPDATED_AT = null;

    protected $fillable = ['note_id', 'open', 'staff_member_id'];

    protected function casts(): array
    {
        return ['open' => 'boolean'];
    }

    /**
     * @param  list<string>  $noteIds
     * @return array<string, bool>
     */
    public static function of(array $noteIds): array
    {
        /** @var array<string, bool> */
        return self::query()->whereIn('note_id', $noteIds)->orderBy('id')->get()->mapWithKeys(fn (self $o): array => [$o->note_id => $o->open])->all();
    }
}
