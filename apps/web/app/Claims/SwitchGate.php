<?php

declare(strict_types=1);

namespace App\Claims;

use App\ClaimTrial\SwitchAid;
use App\ClaimTrial\SwitchCertificate;
use App\Country\Country;

/**
 * No claim of a real patient goes through a switch that has not certified our program, or to a medical aid that HQ has not opened.
 * The test switch needs neither: it lives in our own program, and the catalogue does not have it on the live system.
 */
final readonly class SwitchGate
{
    public const string TEST = 'test';

    public function isApproved(string $service): bool
    {
        return $service === self::TEST || $this->certificate($service) !== null;
    }

    public function isOpen(string $service, string $scheme): bool
    {
        return $service === self::TEST || ($this->certificate($service) !== null && SwitchAid::query()->where(['service' => $service, 'plain' => self::plain($scheme)])->whereNull('stopped_at')->exists());
    }

    public function certificate(string $service): ?SwitchCertificate
    {
        $today = Country::here()->today()->toDateString();

        return SwitchCertificate::query()->where('service', $service)->whereNull('stopped_at')->where('day', '<=', $today)->where(fn ($q) => $q->whereNull('until')->orWhere('until', '>=', $today))->orderByDesc('day')->orderByDesc('id')->first();
    }

    /** "Demo Scheme (Blue)" and "demo scheme blue" are one. */
    public static function plain(string $scheme): string
    {
        return mb_substr((string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($scheme)), 0, 80);
    }
}
