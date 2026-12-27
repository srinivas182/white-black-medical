<?php

declare(strict_types=1);

namespace App\Online;

use App\Bills\Bill;
use App\Connections\Connections;
use App\OwnPart\OwnMoney;
use App\Refusal;
use App\Tenancy\CentreContext;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Links with which anybody can pay a bill, without signing in. The page shows no name of the patient and not what was done. */
final readonly class PayLinks
{
    public const int DAYS = 60;

    public function __construct(private Connections $connections, private CentreContext $context, private OwnMoney $money) {}

    public function possible(Bill $bill): bool
    {
        return $bill->corrects_id === null && $bill->open() > 0 && $this->connections->forPayments() !== null && $this->money->due($bill) > 0;
    }

    /** A new link each time. We keep only a fingerprint, so an old one cannot be read from the database. */
    public function make(Bill $bill): string
    {
        if (! $this->possible($bill)) {
            throw new Refusal('This bill cannot be paid online.');
        }

        $word = Str::random(24);
        DB::table('pay_links')->insert(['fingerprint' => hash('sha256', $word), 'for_centre_id' => $this->context->requireCentreId(), 'bill_id' => $bill->id, 'ends_at' => now()->addDays(self::DAYS)]);

        return route('pay', $word);
    }

    /** @return ?array{centre: string, bill: string} */
    public static function find(string $word): ?array
    {
        $found = DB::table('pay_links')->where('fingerprint', hash('sha256', $word))->where('ends_at', '>', now())->first();

        return $found === null ? null : ['centre' => $found->for_centre_id, 'bill' => $found->bill_id];
    }

    /** For the phone of a patient at the desk. */
    public static function picture(string $address): string
    {
        return (new Writer(new ImageRenderer(new RendererStyle(260, 1), new SvgImageBackEnd)))->writeString($address);
    }
}
