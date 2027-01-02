<?php

declare(strict_types=1);

namespace App\Connections;

use App\Connections\Services\BulkSms;
use App\Connections\Services\CdsHooks;
use App\Connections\Services\ClaudeHelper;
use App\Connections\Services\Clickatell;
use App\Connections\Services\CloudSignatures;
use App\Connections\Services\ExpoPush;
use App\Connections\Services\LiveKit;
use App\Connections\Services\MissedCalls;
use App\Connections\Services\Paystack;
use App\Connections\Services\Smtp;
use App\Connections\Services\TestCalls;
use App\Connections\Services\TestClaims;
use App\Connections\Services\TestMedicines;
use App\Connections\Services\TestNotes;
use App\Connections\Services\TestPayments;
use App\Connections\Services\TestPush;
use App\Connections\Services\TestService;
use App\Connections\Services\TestSignatures;
use App\Connections\Services\TestSiteHelper;
use App\Connections\Services\TestViewer;
use App\Connections\Services\WhatsAppCloud;
use App\Refusal;

/**
 * Which outside services can be connected. The words and fields are in packages/domain/connections.json.
 *
 * @phpstan-type Field array{key: string, label: string, secret: bool, optional?: bool}
 * @phpstan-type Offer array{key: string, title: string, fields: list<Field>}
 * @phpstan-type Kind array{kind: string, title: string, what: string, centreOnly?: bool, hqOnly?: bool, services: list<Offer>}
 */
final class Catalogue
{
    private const array SERVICES = ['bulksms' => BulkSms::class, 'clickatell' => Clickatell::class, 'whatsapp_cloud' => WhatsAppCloud::class, 'smtp' => Smtp::class];

    private const array TEST = ['key' => 'test', 'title' => 'Test service', 'fields' => [['key' => 'word', 'label' => 'Type anything. Type "wrong" to see a failure', 'secret' => true]]];

    /** @var list<Kind> */
    private readonly array $kinds;

    public function __construct(string $file, private readonly bool $demo)
    {
        /** @var list<Kind> $kinds */
        $kinds = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        // A kind without any service has no card yet.
        $this->kinds = array_values(array_filter(array_map(fn (array $k): array => [...$k, 'services' => $demo ? [...$k['services'], self::TEST] : $k['services']], $kinds), fn (array $k): bool => $k['services'] !== []));
    }

    /**
     * HQ never takes the money of patients, so it has no card for online payment. The phone apps belong to HQ, so a centre has no card for them.
     *
     * @return list<Kind>
     */
    public function kinds(bool $hq): array
    {
        return array_values(array_filter($this->kinds, fn (array $k): bool => ! ($k[$hq ? 'centreOnly' : 'hqOnly'] ?? false)));
    }

    /** @return Offer */
    public function offer(string $kind, string $service): array
    {
        foreach ($this->kinds as $k) {
            foreach ($k['services'] as $offer) {
                if ($k['kind'] === $kind && $offer['key'] === $service) {
                    return $offer;
                }
            }
        }

        throw new Refusal('This service cannot be connected.');
    }

    public function payments(string $key): PaymentService
    {
        return match (true) {
            $key === 'test' && $this->demo => app(TestPayments::class),
            $key === 'paystack' => app(Paystack::class),
            default => throw new Refusal('This service cannot be connected.'),
        };
    }

    public function calls(string $key): CallService
    {
        return match (true) {
            $key === 'test' && $this->demo => app(TestCalls::class),
            $key === 'livekit' => app(LiveKit::class),
            default => throw new Refusal('This service cannot be connected.'),
        };
    }

    public function signatures(string $key): SignatureService
    {
        return match (true) {
            $key === 'test' && $this->demo => app(TestSignatures::class),
            $key === 'csc' => app(CloudSignatures::class),
            default => throw new Refusal('This service cannot be connected.'),
        };
    }

    public function checks(string $key): MedicineCheck
    {
        return match (true) {
            $key === 'test' && $this->demo => new TestMedicines,
            $key === 'cds' => app(CdsHooks::class),
            default => throw new Refusal('This service cannot be connected.'),
        };
    }

    public function push(string $key): PushService
    {
        return match (true) {
            $key === 'test' && $this->demo => new TestPush,
            $key === 'expo' => app(ExpoPush::class),
            default => throw new Refusal('This service cannot be connected.'),
        };
    }

    /** Only for the public website. */
    public function helpers(string $key): SiteHelper
    {
        return match (true) {
            $key === 'test' && $this->demo => new TestSiteHelper,
            $key === 'claude' => app(ClaudeHelper::class),
            default => throw new Refusal('This service cannot be connected.'),
        };
    }

    public function phones(string $key): PhoneService
    {
        return match (true) {
            $key === 'test' && $this->demo => new MissedCalls(true),
            $key === 'call_hook' => new MissedCalls,
            default => throw new Refusal('This service cannot be connected.'),
        };
    }

    /** No real service is chosen: the owner decides first where health data may go. */
    public function notes(string $key): NoteService
    {
        return $key === 'test' && $this->demo ? new TestNotes : throw new Refusal('This service cannot be connected.');
    }

    /** No real viewer is chosen: it has to be licensed, and the owner makes the contract. */
    public function viewers(string $key): ViewerService
    {
        return $key === 'test' && $this->demo ? new TestViewer : throw new Refusal('This service cannot be connected.');
    }

    /** No real switch is chosen: the owner needs a contract first. The test switch is closed on the live system. */
    public function claims(string $key): ClaimService
    {
        return $key === 'test' && $this->demo ? app(TestClaims::class) : throw new Refusal('This service cannot be connected.');
    }

    public function service(string $key): MessageService
    {
        if ($key === 'test' && $this->demo) {
            return new TestService;
        }

        return app(self::SERVICES[$key] ?? throw new Refusal('This service cannot be connected.'));
    }
}
