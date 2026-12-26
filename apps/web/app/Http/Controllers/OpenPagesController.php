<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Apps\AppRules;
use App\Country\Country;
use App\Privacy\Leaving;
use Inertia\Inertia;
use Inertia\Response;

/** Pages that everybody can read without signing in. Both stores link to them. */
final class OpenPagesController extends Controller
{
    public function __construct(private readonly AppRules $rules) {}

    public function privacy(): Response
    {
        return $this->page('privacy');
    }

    public function support(): Response
    {
        return $this->page('support');
    }

    public function delete(): Response
    {
        return $this->page('delete');
    }

    private function page(string $page): Response
    {
        return Inertia::render('OpenPage', ['page' => $page, 'contact' => $this->rules->contact(), 'emergency' => Country::of(config()->string('platform.country'))->emergency, 'days' => Leaving::DAYS]);
    }
}
