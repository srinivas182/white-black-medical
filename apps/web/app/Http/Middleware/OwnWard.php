<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Wards\WardDoor;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Stands behind the door of the centre: every address with a patient, a stay, an admission or a planned day in it. */
final readonly class OwnWard
{
    private const array KINDS = ['patient', 'stay', 'admission', 'coming'];

    public function __construct(private WardDoor $door) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $centre = $request->attributes->get(Centre::class);
        $me = $request->attributes->get(StaffMember::class);

        if ($centre instanceof Centre && $me instanceof StaffMember) {
            foreach (self::KINDS as $kind) {
                $id = $request->route($kind);
                $stop = is_string($id) && str($id)->isUuid() ? $this->door->stop($request, $centre, $me, $kind, $id) : null;

                if ($stop !== null) {
                    return $stop;
                }
            }
        }

        return $next($request);
    }
}
