<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Centres\Centre;
use App\Connections\Catalogue;
use App\Connections\CentreConnection;
use App\Connections\SendFailed;
use App\Country\Country;
use App\Http\Controllers\Controller;
use App\Online\OnlineDesk;
use App\Online\OnlinePayment;
use App\Online\Refund;
use App\Online\Refunds;
use App\Tenancy\CentreContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** The payment service calls here when something changed. We check the signature, and then ask the service ourselves. */
final class PaymentHookController extends Controller
{
    public function __invoke(Request $request, string $centre, string $hook, CentreContext $context): Response
    {
        $place = Centre::query()->findOrFail($centre);

        try {
            $context->run($place->id, function () use ($request, $place, $hook): void {
                $connection = CentreConnection::query()->where('kind', 'online')->findOrFail($hook);
                $service = app(Catalogue::class)->payments($connection->service);
                $headers = array_map(fn (array $v): string => (string) ($v[0] ?? ''), $request->headers->all());
                abort_unless($service->isSigned($connection->keys, $request->getContent(), $headers), 403);
                $reference = $service->referenceIn($request->json()->all());
                $try = Str::isUuid($reference) ? OnlinePayment::query()->find($reference) : null;

                // The centre may sell other things through the same account. Those calls are not for us.
                if ($try === null) {
                    return;
                }

                $country = Country::of($place->country);
                app(OnlineDesk::class)->look($try, $country);

                foreach (Refund::query()->where(['online_payment_id' => $try->id, 'state' => 'sent'])->get() as $refund) {
                    app(Refunds::class)->push($refund, $country);
                }
            });
        } catch (SendFailed) {
            // The service calls again later.
            return response('', 503);
        }

        return response('', 200);
    }
}
