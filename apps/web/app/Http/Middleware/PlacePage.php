<?php

declare(strict_types=1);

namespace App\Http\Middleware;

/** Marks a page on which the browser may ask for the place. Everywhere else it is shut. See SecurityHeaders. */
final class PlacePage {}
