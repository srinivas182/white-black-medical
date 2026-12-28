<?php

declare(strict_types=1);

namespace App\Tenancy;

use App\Centres\MenuNumbers;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;

/**
 * Tells the database which centre the current work belongs to.
 *
 * The centre is set for one transaction only, so a reused connection
 * (queue worker, Octane, connection pool) can never carry it to the next request.
 * Without a centre, protected tables return no rows and accept no rows.
 */
final class CentreContext
{
    private ?string $centreId = null;

    public function __construct(private readonly Connection $db) {}

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    public function run(string $centreId, Closure $work): mixed
    {
        if (! Str::isUuid($centreId)) {
            throw new InvalidArgumentException('The centre ID must be a UUID.');
        }

        if ($this->centreId !== null && $this->centreId !== $centreId) {
            throw new LogicException('Work for one centre cannot switch to another centre.');
        }

        $previous = $this->centreId;

        try {
            return $this->db->transaction(function () use ($centreId, $previous, $work): mixed {
                $this->tellDatabase($centreId);
                $previous === null && $this->db->forgetRecordModificationState();
                $this->centreId = $centreId;
                $result = $work();
                // Inside an outer transaction the setting would live on, so it is put back by hand.
                $this->tellDatabase($previous ?? '');
                // Only when it is saved: until then others still read what was there before.
                $previous === null && $this->db->hasModifiedRecords() && $this->db->afterCommit(fn () => MenuNumbers::changed($centreId));

                return $result;
            });
        } finally {
            $this->centreId = $previous;
        }
    }

    public function currentCentreId(): ?string
    {
        return $this->centreId;
    }

    /** For code that makes no sense outside a centre. */
    public function requireCentreId(): string
    {
        return $this->centreId ?? throw new LogicException('This work needs a centre.');
    }

    private function tellDatabase(string $centreId): void
    {
        $this->db->select("select set_config('app.centre_id', ?, true)", [$centreId]);
    }
}
