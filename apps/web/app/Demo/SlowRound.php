<?php

declare(strict_types=1);

namespace App\Demo;

use RuntimeException;

/** Making a fresh place took too long. The message says which question to the database took the most time. */
final class SlowRound extends RuntimeException {}
