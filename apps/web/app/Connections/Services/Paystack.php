<?php

declare(strict_types=1);

namespace App\Connections\Services;

use App\Connections\PaymentAnswer;
use App\Connections\PaymentService;
use App\Connections\SendFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * https://paystack.com/docs/api/transaction, https://paystack.com/docs/payments/refunds
 * and https://paystack.com/docs/v2/developer-tools/integration/webhooks
 */
final class Paystack implements PaymentService
{
    private const string API = 'https://api.paystack.co';

    private const int CLOCK = 300;

    public function start(array $keys, string $reference, int $cents, string $currency, string $back): string
    {
        // Paystack wants an email address. It gets the one of the centre: the patient stays unknown to the service.
        $answer = $this->ask($keys, 'post', '/transaction/initialize', [
            'reference' => $reference, 'amount' => $cents, 'currency' => $currency, 'email' => $keys['email'], 'callback_url' => $back, 'metadata' => ['cancel_action' => $back],
        ]);
        $page = $this->good($answer)->json('data.authorization_url');

        // The browser of a patient is sent there, so it must be a page of Paystack.
        return is_string($page) && preg_match('#^https://([a-z0-9-]+\.)*paystack\.(com|co)/#', $page) === 1 ? $page : throw new SendFailed('The service gave no page to pay on.');
    }

    public function look(array $keys, string $reference): PaymentAnswer
    {
        $answer = $this->ask($keys, 'get', '/transaction/verify/'.rawurlencode($reference));

        // Not known yet: nobody opened the page.
        if (in_array($answer->status(), [400, 404], true)) {
            return new PaymentAnswer('open');
        }

        $data = $this->good($answer)->json('data');

        if (! is_array($data) || ($data['reference'] ?? null) !== $reference) {
            throw new SendFailed('The service gave an answer about another payment.');
        }

        return match ($data['status'] ?? null) {
            'success' => new PaymentAnswer('paid', (int) ($data['amount'] ?? 0), (string) ($data['currency'] ?? '')),
            'failed' => new PaymentAnswer('failed'),
            default => new PaymentAnswer('open'),
        };
    }

    public function giveBack(array $keys, string $reference, string $refund, int $cents, string $currency): void
    {
        $answer = $this->ask($keys, 'post', '/refund', ['transaction' => $reference, 'amount' => $cents, 'currency' => $currency, 'reference' => $refund]);

        // 409: this refund is there already, so an earlier call did arrive.
        $answer->status() === 409 || $this->good($answer);
    }

    public function lookBack(array $keys, string $refund, int $cents): string
    {
        $found = $this->good($this->ask($keys, 'get', '/refund', ['reference' => $refund]))->json('data.0');

        if (! is_array($found) || (int) ($found['amount'] ?? 0) !== $cents) {
            return 'sent';
        }

        return match ($found['status'] ?? null) {
            'processed' => 'done', 'failed' => 'failed', default => 'sent'
        };
    }

    public function isSigned(array $keys, string $body, array $headers): bool
    {
        $secret = $keys['signing_secret'] ?? '';
        $new = $headers['paystack-signature'] ?? '';

        if ($secret !== '' && preg_match('/(?:^|,)\s*t=(\d{1,12})/', $new, $time) === 1 && abs(now()->getTimestamp() - (int) $time[1]) <= self::CLOCK) {
            $right = hash_hmac('sha512', $time[1].'.'.$body, $secret);
            preg_match_all('/v1=[^,:]*:([0-9a-f]{128})/', $new, $signs);

            foreach ($signs[1] as $sign) {
                if (hash_equals($right, $sign)) {
                    return true;
                }
            }
        }

        // The older signature, for accounts that do not have a signing secret yet.
        return hash_equals(hash_hmac('sha512', $body, $keys['secret_key']), $headers['x-paystack-signature'] ?? '');
    }

    public function referenceIn(array $call): ?string
    {
        $data = is_array($call['data'] ?? null) ? $call['data'] : [];
        $found = $data['transaction_reference'] ?? (is_array($data['transaction'] ?? null) ? ($data['transaction']['reference'] ?? null) : null) ?? $data['reference'] ?? null;

        return is_string($found) ? $found : null;
    }

    public function test(array $keys): void
    {
        $this->good($this->ask($keys, 'get', '/transaction', ['perPage' => 1]));
    }

    public function isPractice(array $keys): bool
    {
        return str_starts_with($keys['secret_key'], 'sk_test_');
    }

    /**
     * @param  array<string, string>  $keys
     * @param  array<string, mixed>  $data
     */
    private function ask(array $keys, string $method, string $path, array $data = []): Response
    {
        try {
            $call = Http::timeout(8)->withToken($keys['secret_key'])->acceptJson()->withoutRedirecting();

            return $method === 'get' ? $call->get(self::API.$path, $data) : $call->post(self::API.$path, $data);
        } catch (ConnectionException) {
            throw SendFailed::silent();
        }
    }

    private function good(Response $answer): Response
    {
        return $answer->successful() && $answer->json('status') === true ? $answer : throw ($answer->successful() ? new SendFailed('The service refused this.') : SendFailed::status($answer->status(), 'this'));
    }
}
