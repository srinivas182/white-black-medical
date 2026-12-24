<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Centres\Centre;
use App\Connections\CentreConnection;
use App\Connections\Connection;
use App\Connections\HqConnection;
use App\Http\Controllers\Controller;
use App\Messages\CentreMessage;
use App\Messages\HqMessage;
use App\Messages\Messenger;
use App\Patients\PatientBook;
use App\Tenancy\CentreContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** WhatsApp tells us here if a message arrived, and when somebody writes STOP. Only calls signed by Meta count. */
// The services come per call, not in the constructor: a kept controller would hold the centre of an older call.
final class WhatsAppHookController extends Controller
{
    private const array STOP = ['stop', 'unsubscribe', 'opt out', 'optout', 'end', 'cancel'];

    /** Meta asks once if this address is really ours. PHP turns the dots in hub.mode into underscores. */
    public function hello(Request $request, string $place, string $hook, CentreContext $context): Response
    {
        $known = $this->within($context, $place, fn (): bool => $this->connection($place, $hook) !== null);
        abort_unless($known && $request->query('hub_mode') === 'subscribe' && hash_equals($hook, $request->string('hub_verify_token')->toString()), 403);

        return response($request->string('hub_challenge')->toString(), 200, ['Content-Type' => 'text/plain']);
    }

    public function hear(Request $request, string $place, string $hook, CentreContext $context, Messenger $messenger, PatientBook $patients): Response
    {
        $this->within($context, $place, function () use ($request, $place, $hook, $messenger, $patients): void {
            $connection = $this->connection($place, $hook) ?? abort(404);
            $signature = 'sha256='.hash_hmac('sha256', $request->getContent(), $connection->keys['app_secret'] ?? '');
            abort_unless(($connection->keys['app_secret'] ?? '') !== '' && hash_equals($signature, (string) $request->header('X-Hub-Signature-256')), 403);

            foreach ($request->array('entry') as $entry) {
                foreach ($entry['changes'] ?? [] as $change) {
                    $this->statuses($messenger, $place, $change['value']['statuses'] ?? []);
                    $place === 'hq' || $this->replies($patients, $change['value']['messages'] ?? []);
                }
            }
        });

        return response('', 200);
    }

    /** @param  array<int, mixed>  $statuses */
    private function statuses(Messenger $messenger, string $place, array $statuses): void
    {
        foreach ($statuses as $status) {
            $id = $status['id'] ?? null;
            $said = $status['status'] ?? null;

            if (! is_string($id) || ! in_array($said, ['delivered', 'read', 'failed'], true)) {
                continue;
            }

            $message = ($place === 'hq' ? HqMessage::query() : CentreMessage::query())->where('service_id', $id)->lockForUpdate()->first();
            $message === null || $messenger->report($message, $said !== 'failed');
        }
    }

    /** @param  array<int, mixed>  $replies */
    private function replies(PatientBook $patients, array $replies): void
    {
        foreach ($replies as $reply) {
            $text = $reply['text']['body'] ?? null;

            if (is_string($text) && is_string($reply['from'] ?? null) && in_array(mb_strtolower(trim($text, " \n\r\t.!")), self::STOP, true)) {
                $patients->stopMessages('+'.ltrim($reply['from'], '+'));
            }
        }
    }

    private function connection(string $place, string $hook): ?Connection
    {
        return ($place === 'hq' ? HqConnection::query() : CentreConnection::query())->where('kind', 'whatsapp')->find($hook);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function within(CentreContext $context, string $place, Closure $work): mixed
    {
        if ($place === 'hq') {
            return HqConnection::query()->getConnection()->transaction($work);
        }

        abort_unless(Centre::query()->whereKey($place)->exists(), 404);

        return $context->run($place, $work);
    }
}
