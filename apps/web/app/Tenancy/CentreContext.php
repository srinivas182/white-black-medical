<?php

declare(strict_types=1);

namespace App\Tenancy;

use Closure;
use Illuminate\Database\ConnectionInterface;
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

    public function __construct(private readonly ConnectionInterface $db) {}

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
            return $this->db->transaction(function () use ($centreId, $work): mixed {
                $this->db->select("select set_config('app.centre_id', ?, true)", [$centreId]);
                $this->centreId = $centreId;

                return $work();
            });
        } finally {
            $this->centreId = $previous;
        }
    }

    public function currentCentreId(): ?string
    {
        return $this->centreId;
    }
}
