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

    /** @return array{kind: string, title: string, text: string} */
    protected function changeWords(string $state): array
    {
        return $this->done('The change is on its way', $state === 'waiting' ? 'The owner or practice manager must say yes. It starts 24 hours after that. The old account goes on until then.' : 'It starts in 72 hours, because nobody else can say yes. The old account goes on until then.');
    }

    protected function allow(Request $request, Ability $ability): void
    {
        abort_unless($this->me($request)->may($ability), 403);
    }

    /**
     * What the frame of every centre page needs.
     *
     * @return array{centre: array<string, string>, look: array{colour: ?string, logo: ?string}, support: ?array<string, mixed>, me: array<string, mixed>, can: array<string, bool>, safety: int}
     */
    protected function frame(Request $request): array
    {
        return app(CentreHome::class)->frame($this->centre($request), $this->me($request), $request->is('api/*'));
    }
}
