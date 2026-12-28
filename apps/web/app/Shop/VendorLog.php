<?php

declare(strict_types=1);

namespace App\Shop;

use App\Country\Country;
use App\Delivery\CrewMember;
use App\Identity\HqMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** What happened to a vendor, by its own people and by HQ. Lines are only added. */
final class VendorLog
{
    /**
     * @param  array<string, string>  $details
     * @param  ?string  $centre  When a centre did it: its name, never a person
     */
    public function add(string $vendorId, VendorMember|CrewMember|HqMember|null $by, string $action, array $details = [], ?string $centre = null): void
    {
        DB::table('vendor_activities')->insert([
            'vendor_id' => $vendorId, 'actor' => $by instanceof VendorMember || $by instanceof CrewMember ? $by->name : ($centre ?? 'Black and White Medicals'), 'hq' => ! $by instanceof VendorMember && ! $by instanceof CrewMember && $centre === null,
            'action' => $action, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);

        // HQ sees which of its people did it. The vendor sees "Black and White Medicals".
        if ($by instanceof HqMember) {
            $this->hqOnly($by, $action, [...$details, 'vendor_id' => $vendorId]);
        }
    }

    /** @param  array<string, string>  $details */
    public function hqOnly(HqMember $by, string $action, array $details): void
    {
        DB::table('hq_activities')->insert(['hq_member_id' => $by->id, 'actor' => $by->name, 'action' => $action, 'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }

    /** @return list<array{id: int, actor: string, action: string, details: array<string, string>, at: string}> */
    public function latest(string $vendorId, int $most = 30): array
    {
        return array_values(DB::table('vendor_activities')->where('vendor_id', $vendorId)->orderByDesc('id')->limit($most)->get()->map(fn (object $a): array => [
            'id' => (int) $a->id, 'actor' => $a->actor, 'action' => $a->action, 'details' => json_decode((string) $a->details, true), 'at' => Carbon::parse($a->created_at)->setTimezone(Country::zone())->format('j M Y, H:i'),
        ])->all());
    }
}
