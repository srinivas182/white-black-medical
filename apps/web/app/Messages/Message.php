<?php

declare(strict_types=1);

namespace App\Messages;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A line in the outbox.
 *
 * @property string $id
 * @property string $template
 * @property string $phone
 * @property ?array<string, string> $values
 * @property list<string> $ways
 * @property ?string $way
 * @property string $state waiting, sending, sent, delivered, failed or test
 * @property ?string $reason
 * @property int $tries
 * @property ?string $service_id
 * @property ?Carbon $send_after
 * @property Carbon $created_at
 */
abstract class Message extends Model
{
    use HasUuids;

    /** The own words of the centre, with blanks. HQ has none. */
    public function ownText(): ?string
    {
        return null;
    }

    protected $fillable = ['template', 'phone', 'values', 'ways', 'way', 'state', 'reason', 'tries', 'service_id', 'send_after', 'sent_at', 'patient_id', 'about', 'own_text'];

    protected $attributes = ['values' => null, 'way' => null, 'reason' => null, 'tries' => 0, 'service_id' => null, 'send_after' => null, 'sent_at' => null];

    protected function casts(): array
    {
        return ['ways' => 'array', 'tries' => 'integer', 'send_after' => 'datetime', 'sent_at' => 'datetime'];
    }
}
