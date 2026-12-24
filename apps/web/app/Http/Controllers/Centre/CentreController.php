<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Access\Ability;
use App\Access\RoleBook;
use App\Centres\Centre;
use App\Centres\CentreHome;
use App\Centres\StaffMember;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use RuntimeException;

/** Base for every page inside a centre. */
abstract class CentreController extends Controller
{
    public function __construct(protected readonly RoleBook $roles) {}

    protected function centre(Request $request): Centre
    {
        $centre = $request->attributes->get(Centre::class);

        return $centre instanceof Centre ? $centre : throw new RuntimeException('No centre is open.');
    }

    protected function me(Request $request): StaffMember
    {
        $me = $request->attributes->get(StaffMember::class);

        return $me instanceof StaffMember ? $me : throw new RuntimeException('No centre is open.');
    }

    protected function allow(Request $request, Ability $ability): void
    {
        abort_unless($this->me($request)->may($ability), 403);
    }

    /**
     * What the frame of every centre page needs.
     *
     * @return array{centre: array<string, string>, me: array<string, mixed>, can: array<string, bool>}
     */
    protected function frame(Request $request): array
    {
        return app(CentreHome::class)->frame($this->centre($request), $this->me($request));
    }
}
