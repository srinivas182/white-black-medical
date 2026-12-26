<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Centres\Centre;
use App\Connections\Catalogue;
use App\Connections\CentreConnection;
use App\Country\Country;
use App\Http\Controllers\Controller;
use App\Identity\Phone;
use App\PhoneDesk\PhoneBook;
use App\Tenancy\CentreContext;
use App\Updates\Updates;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;

/** The phone service of a centre tells about a missed call. It becomes a call back on the list. */
final class CallHookController extends Controller
{
    public function __invoke(Request $request, string $centre, string $hook, CentreContext $context): Response
    {
        $place = Centre::query()->findOrFail($centre);
        $context->run($place->id, function () use ($request, $place, $hook): void {
            $connection = CentreConnection::query()->where(['kind' => 'phone', 'active' => true, 'test_ok' => true])->findOrFail($hook);
            $service = app(Catalogue::class)->phones($connection->service);
            abort_unless($service->isSigned($connection->keys, $request->getContent(), (string) $request->header('X-Signature')), 403);
            $missed = $service->missed($connection->keys, $request->getContent());
            $country = Country::of($place->country);

            if ($missed === null || ! app(Updates::class)->has(PhoneBook::UPDATE, $place)) {
                return;
            }

            try {
                app(PhoneBook::class)->missed($missed['id'], (string) Phone::from($missed['from'], $country->code), $country);
            } catch (InvalidArgumentException) {
                // Hidden or foreign numbers: nobody could call back.
            }
        });

        return response('', 200);
    }
}
