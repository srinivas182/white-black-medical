<?php

declare(strict_types=1);

namespace App\LabQuality;

use App\Security\LockedByCentre;
use App\Tenancy\BelongsToCentre;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One version of a method. As soon as a second person has approved it, its words never change.
 *
 * @property string $id
 * @property string $method_id
 * @property int $number
 * @property ?string $words
 * @property ?string $changed
 * @property ?int $pdf_bytes
 * @property ?string $pdf_print
 * @property string $state draft, current or old
 * @property string $made_by
 * @property ?string $approved_by
 * @property ?Carbon $approved_at
 * @property ?string $valid_until
 * @property ?string $alone Why nobody else has approved it. Only for a policy
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class LabMethodVersion extends Model
{
    use BelongsToCentre, HasUuids;

    protected $fillable = ['method_id', 'number', 'words', 'changed', 'pdf_bytes', 'pdf_print', 'state', 'made_by', 'approved_by', 'approved_at', 'valid_until', 'alone'];

    protected $attributes = ['words' => null, 'changed' => null, 'pdf_bytes' => null, 'pdf_print' => null, 'state' => 'draft', 'approved_by' => null, 'approved_at' => null, 'valid_until' => null, 'alone' => null];

    protected function casts(): array
    {
        return ['alone' => LockedByCentre::class, 'number' => 'integer', 'pdf_bytes' => 'integer', 'approved_at' => 'datetime'];
    }

    /** With the fingerprint in the name, so a new file never takes the place of an old one. */
    public function path(): string
    {
        return "centres/{$this->getAttribute('centre_id')}/methods/{$this->id}-{$this->pdf_print}.pdf";
    }

    /** Changes with every word and with the file. So nobody approves something that he has not seen. */
    public function print(): string
    {
        return substr(hash('sha256', json_encode([$this->words, $this->changed, $this->pdf_print], JSON_THROW_ON_ERROR)), 0, 24);
    }
}
