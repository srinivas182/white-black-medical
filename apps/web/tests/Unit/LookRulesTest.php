<?php

declare(strict_types=1);

use App\Safety\LookRules;
use App\Safety\NoticeDesk;
use App\Safety\SafetyRules;

$rules = fn (): LookRules => new LookRules(new SafetyRules(__DIR__.'/../../../../packages/domain/safety.json', 'ZA'));
$nurse = ['name' => 'Thandi Radebe', 'phone' => '+27821110001'];
$doctor = ['name' => 'Dr Naledi Mokoena', 'phone' => '+27821110002'];

it('asks about files of the team and of the family, and about looks without a reason', function (array $patient, bool $reason, array $why) use ($rules, $nurse, $doctor): void {
    expect($rules()->reasons($nurse, $patient, [$doctor], $reason))->toBe($why);
})->with([
    'own file' => [['name' => 'Thandi  radebe', 'last' => 'radebe', 'phone' => null], true, ['self']],
    'own phone' => [['name' => 'T Radebe', 'last' => 'Radebe', 'phone' => '+27821110001'], true, ['self']],
    'colleague, without the title' => [['name' => 'Naledi Mokoena', 'last' => 'Mokoena', 'phone' => null], true, ['colleague']],
    'family' => [['name' => 'Sipho Radebe', 'last' => 'Radebe', 'phone' => '+27821119999'], true, ['family']],
    'nobody it knows' => [['name' => 'Sipho Khumalo', 'last' => 'Khumalo', 'phone' => null], true, []],
    'no visit' => [['name' => 'Sipho Khumalo', 'last' => 'Khumalo', 'phone' => null], false, ['no_reason']],
]);

it('compares many files with what is usual for this person', function () use ($rules): void {
    expect($rules()->many(39, []))->toBeFalse()->and($rules()->many(40, []))->toBeTrue()->and($rules()->many(60, [30, 25, 28]))->toBeFalse()->and($rules()->many(84, [30, 25, 28]))->toBeTrue();
});

it('knows the same batch when somebody types it in another way', function (): void {
    expect(NoticeDesk::plain('Lot 7a'))->toBe(NoticeDesk::plain('LOT-7A'))->and(NoticeDesk::plain('LOT-7'))->not->toBe(NoticeDesk::plain('LOT-71'));
});
