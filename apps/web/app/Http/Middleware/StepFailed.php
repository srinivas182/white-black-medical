<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** Carries the ready error page out of the transaction, so the transaction is undone. */
final class StepFailed extends RuntimeException
{
    public function __construct(public readonly Response $response)
    {
        parent::__construct('The step failed.');
    }
}
