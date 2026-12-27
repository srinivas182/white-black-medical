<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Centres\Centre;
use App\Employers\Employer;
use App\Employers\EmployerDesk;
use App\Employers\EmployerPerson;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Opens the page of an employer, inside the one centre that let it in. Agreement and person are read each time, so stopped access ends at once. */
final readonly class EnterEmployer
{
    public function __construct(private CentreContext $context, private EmployerDesk $desk) {}

    public static function choose(Request $request, string $employerId): void
    {
        $request->session()->put('employer_id', $employerId);
    }

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->session()->get('employer_id');
        $door = is_string($id) ? DB::table('employer_doors')->where(['account_id' => $request->user()?->getAuthIdentifier(), 'employer_id' => $id])->first() : null;
        $centre = $door === null ? null : Centre::query()->where(['cell' => config()->string('platform.cell'), 'status' => 'active'])->find((string) $door->for_centre_id);

        try {
            $response = $centre === null ? null : $this->context->run($centre->id, fn (): ?Response => $this->inside($request, $next, $centre, (string) $id));
        } catch (StepFailed $failed) {
            return $failed->response;
        }

        if ($response !== null) {
            return $response;
        }

        $request->session()->forget('employer_id');

        return to_route('start')->with('message', ['kind' => 'stopped', 'title' => 'Choose where you work', 'text' => 'You have no open access there. The agreement can be over. Ask the medical centre.']);
    }

    /** @param  Closure(Request): Response  $next */
    private function inside(Request $request, Closure $next, Centre $centre, string $id): ?Response
    {
        $person = EmployerPerson::query()->where(['employer_id' => $id, 'account_id' => $request->user()?->getAuthIdentifier()])->first();
        $employer = Employer::query()->find($id);

        if ($person === null || $employer === null || ! $this->desk->on($centre) || $employer->now($this->desk->today($centre)) !== 'on' || ! $this->desk->mayEnter($person)) {
            return null;
        }

        $person->state === 'active' || $person->update(['state' => 'active']);
        $request->attributes->set(Centre::class, $centre);
        $request->attributes->set(Employer::class, $employer);
        $request->attributes->set(EmployerPerson::class, $person);
        $response = $next($request);

        // Laravel has already turned an error into a page here. Nothing of a failed step may be saved.
        if (($response->exception ?? null) !== null) {
            throw new StepFailed($response);
        }

        return $response;
    }
}
