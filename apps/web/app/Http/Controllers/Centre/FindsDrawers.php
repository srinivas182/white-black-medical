<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Bills\Drawer;
use App\Country\Country;
use Illuminate\Http\Request;

/** Who may open which drawer. The same for website and app. */
trait FindsDrawers
{
    /** The own drawer, or any drawer for the owner, practice manager and finance. */
    protected function drawer(Request $request, string $id): Drawer
    {
        $this->allow($request, Ability::SeeBills);
        $me = $this->me($request);

        return Drawer::query()->with(['payments', 'deposits', 'moves', 'counts'])->when(! $me->may(Ability::SeeAllDrawers), fn ($q) => $q->where('staff_member_id', $me->id))->findOrFail($id);
    }

    /** The own drawer to count, or one that the owner or practice manager counts for somebody who left. */
    protected function mine(Request $request, string $id): Drawer
    {
        $drawer = $this->drawer($request, $id);
        abort_unless($drawer->staff_member_id === $this->me($request)->id || $this->me($request)->may(Ability::AgreeToDrawers), 403);

        return $drawer;
    }

    protected function country(Request $request): Country
    {
        return Country::of($this->centre($request)->country);
    }
}
