<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Apps\AppRules;
use App\Country\Country;
use App\Launch\LaunchGate;
use App\Privacy\Leaving;
use Inertia\Inertia;
use Inertia\Response;

/** Pages that everybody can read without signing in. Both stores link to them. */
final class OpenPagesController extends Controller
{
    public function __construct(private readonly AppRules $rules, private readonly LaunchGate $gate) {}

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

    /** The links stand here only when the apps are out, so nobody is sent to an empty page of a store. */
    public function app(): Response
    {
        return $this->page('app');
    }

    private function page(string $page): Response
    {
        return Inertia::render('OpenPage', ['page' => $page, 'contact' => $this->rules->contact(), 'emergency' => Country::of(config()->string('platform.country'))->emergency, 'days' => Leaving::DAYS, 'apps' => $page !== 'app' || ! $this->gate->isOpen('apps') ? null : ['patient' => $this->rules->links('patient'), 'care' => $this->rules->links('care')]]);
    }
}
