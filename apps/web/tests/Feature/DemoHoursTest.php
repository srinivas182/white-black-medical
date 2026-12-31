<?php

declare(strict_types=1);

/*
 * The demo has hours around now. Just after midnight "ten hours ago" was yesterday, and that broke it once (30 December 2026).
 */
it('makes the demo at every hour of the day', function (string $time): void {
    config(['platform.demo' => true]);
    $this->travelTo(new DateTimeImmutable("2027-09-20 {$time}", new DateTimeZone('Africa/Johannesburg')));
    $this->artisan('demo:centre', ['phone' => '0821960001', 'name' => 'Any hour', '--scripts' => true, '--trips' => '', '--beds' => '', '--coming' => '', '--operations' => '', '--theatre' => true, '--first-days' => true, '--country-rules' => true, '--local-money' => true, '--library' => true, '--lessons' => true, '--own-free' => true, '--local-lab' => true, '--theatre-stock' => '', '--monitors' => true, '--count' => true, '--sleep' => true, '--round' => '', '--nurse' => '', '--day' => '', '--home' => true, '--after' => true, '--close' => true, '--lead' => '', '--stay-bill' => '', '--bill-check' => true, '--failures' => true, '--ward-pilot' => true, '--ward-plan' => true, '--money-day' => true, '--hospital-app' => true, '--claims' => '', '--stay-claims' => true, '--jobs' => '', '--says' => '', '--hospital-report' => true, '--medicines' => '', '--shelf' => true, '--cupboards' => '', '--scans' => true, '--giving' => true, '--ambulances' => '', '--first-hour' => '', '--emergency-board' => true, '--after-care' => ''])->assertSuccessful();
})->with(['just after midnight' => ['00:04'], 'in the morning' => ['09:50'], 'just before midnight' => ['23:56']]);
