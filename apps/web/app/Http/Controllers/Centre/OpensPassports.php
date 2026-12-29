<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Patients\Patient;
use App\Sharing\SharedDoor;
use App\Sharing\ShareRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The same checks for website and app. */
trait OpensPassports
{
    protected function askFor(Request $request, string $patient, SharedDoor $door): void
    {
        $this->allow($request, Ability::OpenPassports);
        $reason = $request->validate(['reason' => ['required', Rule::in(array_keys(app(ShareRules::class)->reasons))]], ['reason.*' => 'Choose why you ask.'])['reason'];
        $door->ask(Patient::query()->findOrFail($patient), $reason, $this->centre($request), $this->me($request));
    }

    protected function openWith(Request $request, string $patient, SharedDoor $door): void
    {
        $this->allow($request, Ability::OpenPassports);
        $data = $request->validate(['code' => ['required', 'string', 'max:20'], 'known' => ['required', Rule::in(array_keys(app(ShareRules::class)->known))]], ['code.*' => 'Type the 8 numbers from the patient.', 'known.*' => 'Say how you know that it is this person.']);
        $door->open(Patient::query()->findOrFail($patient), $data['code'], $data['known'], $this->centre($request), $this->me($request));
    }
}
