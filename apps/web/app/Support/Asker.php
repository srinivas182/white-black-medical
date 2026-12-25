<?php

declare(strict_types=1);

namespace App\Support;

use App\Identity\Account;
use Illuminate\Database\Eloquent\Builder;

/** Who asks HQ for help, and what this person may read. */
final readonly class Asker
{
    /** @param  bool  $all  Reads also the questions of colleagues */
    public function __construct(public string $kind, public Account $account, public string $name, public ?string $centreId = null, public ?string $vendorId = null, public bool $all = false) {}

    /** @return Builder<HelpRequest> */
    public function requests(): Builder
    {
        return HelpRequest::query()->where('kind', $this->kind)
            ->when($this->centreId, fn ($q, string $id) => $q->where('for_centre_id', $id))->when($this->vendorId, fn ($q, string $id) => $q->where('vendor_id', $id))
            ->when(! $this->all, fn ($q) => $q->where('account_id', $this->account->id));
    }
}
