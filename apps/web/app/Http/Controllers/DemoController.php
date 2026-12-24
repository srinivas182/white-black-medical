<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Demo\DemoScreen;
use Inertia\Inertia;
use Inertia\Response;

final class DemoController extends Controller
{
    public function start(): Response
    {
        return Inertia::render('Start');
    }

    public function show(DemoScreen $screen): Response
    {
        return Inertia::render($screen->page());
    }
}
