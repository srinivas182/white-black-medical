<?php

declare(strict_types=1);

namespace App\Service;

use App\Delivery\CrewMember;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A machine lent to a centre for one repair. State, photo and name when it goes out and when it comes back.
 *
 * @property string $id
 * @property int $number
 * @property string $loan_machine_id
 * @property string $service_job_id
 * @property string $vendor_id
 * @property string $branch_id
 * @property string $for_centre_id
 * @property string $stage offered, agreed, out, back, lost, no or cancelled
 * @property int $value_cents
 * @property string $terms
 * @property string $due_on
 * @property ?string $agreed_by
 * @property ?Carbon $agreed_at
 * @property ?string $crew_id
 * @property ?string $day
 * @property ?string $code
 * @property int $code_tries
 * @property ?Carbon $out_at
 * @property ?string $out_state
 * @property ?string $out_words
 * @property ?string $out_by
 * @property ?string $out_signer
 * @property ?string $out_proof
 * @property bool $out_photo
 * @property ?Carbon $back_at
 * @property ?string $back_state
 * @property ?string $back_words
 * @property ?string $back_by
 * @property ?string $back_signer
 * @property ?string $back_proof
 * @property bool $back_photo
 * @property ?bool $erased
 * @property list<string> $told
 * @property Carbon $created_at
 * @property-read LoanMachine $machine
 * @property-read ServiceJob $job
 * @property-read ?CrewMember $crew
 */
final class Loan extends Model
{
    use HasUuids;

    protected $fillable = ['loan_machine_id', 'service_job_id', 'vendor_id', 'branch_id', 'for_centre_id', 'stage', 'value_cents', 'terms', 'due_on', 'agreed_by', 'agreed_at', 'crew_id', 'day', 'code', 'code_tries', 'out_at', 'out_state', 'out_words', 'out_by', 'out_signer', 'out_proof', 'out_photo', 'back_at', 'back_state', 'back_words', 'back_by', 'back_signer', 'back_proof', 'back_photo', 'erased', 'told'];

    protected $attributes = ['stage' => 'offered', 'code_tries' => 0, 'out_photo' => false, 'back_photo' => false, 'told' => '[]'];

    protected $hidden = ['code', 'agreed_by', 'out_by', 'out_signer', 'back_by', 'back_signer'];

    protected function casts(): array
    {
        return ['number' => 'integer', 'value_cents' => 'integer', 'code_tries' => 'integer', 'told' => 'array', 'out_photo' => 'boolean', 'back_photo' => 'boolean', 'erased' => 'boolean', 'code' => 'encrypted', 'out_by' => 'encrypted', 'out_signer' => 'encrypted', 'back_by' => 'encrypted', 'back_signer' => 'encrypted', 'agreed_at' => 'datetime', 'out_at' => 'datetime', 'back_at' => 'datetime'];
    }

    /** @return BelongsTo<LoanMachine, $this> */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(LoanMachine::class, 'loan_machine_id');
    }

    /** @return BelongsTo<ServiceJob, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    /** @return BelongsTo<CrewMember, $this> */
    public function crew(): BelongsTo
    {
        return $this->belongsTo(CrewMember::class, 'crew_id');
    }
}
