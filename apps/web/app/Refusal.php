<?php

declare(strict_types=1);

namespace App;

use RuntimeException;

/** A step that is not allowed, with words for the person on the screen. Shown as the yellow "stopped" message. */
final class Refusal extends RuntimeException {}
