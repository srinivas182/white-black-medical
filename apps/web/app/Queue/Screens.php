<?php

declare(strict_types=1);

namespace App\Queue;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Refusal;
use Illuminate\Support\Str;

/** Connects a television: it shows a code, the desk types the code. Nobody types a long address on a remote control. */
final readonly class Screens
{
    public const int CODE_MINUTES = 30;

    private const int MOST = 10;

    /** Without letters and numbers that look the same. */
    private const string LETTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private ActivityLog $log) {}

    public function known(?string $word): ?Screen
    {
        return $word === null || $word === '' ? null : Screen::query()->where('word_mark', self::mark($word))->first();
    }

    /** A new code for a television that is not connected yet. Only its fingerprint is kept. */
    public function code(string $word): string
    {
        Screen::query()->whereNull('for_centre_id')->where('updated_at', '<', now()->subDay())->delete();
        $code = '';

        for ($i = 0; $i < 6; $i++) {
            $code .= self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)];
        }

        Screen::query()->updateOrCreate(['word_mark' => self::mark($word)], ['code_mark' => self::mark($code), 'code_ends_at' => now()->addMinutes(self::CODE_MINUTES)]);

        return $code;
    }

    public function connect(string $code, string $name, Centre $centre, StaffMember $by): void
    {
        $screen = Screen::query()->whereNull('for_centre_id')->where('code_mark', self::mark(strtoupper(Str::squish(str_replace([' ', '-'], '', $code)))))->where('code_ends_at', '>', now())->lockForUpdate()->first();
        $screen ?? throw new Refusal('This code does not fit. Look at the screen again: the code changes after a while.');

        if (Screen::query()->where('for_centre_id', $centre->id)->count() >= self::MOST) {
            throw new Refusal('You have '.self::MOST.' screens. Take one off first.');
        }

        $screen->update(['for_centre_id' => $centre->id, 'name' => $name, 'code_mark' => null, 'code_ends_at' => null, 'seen_at' => now()]);
        $this->log->centre($by, 'queue.screen', ['name' => $name]);
    }

    public function end(string $id, Centre $centre, StaffMember $by): void
    {
        $screen = Screen::query()->where('for_centre_id', $centre->id)->findOrFail($id);
        $screen->delete();
        $this->log->centre($by, 'queue.screen_ended', ['name' => (string) $screen->name]);
    }

    /** @return list<array{id: string, name: string, on: bool}> */
    public function of(Centre $centre): array
    {
        return array_values(Screen::query()->where('for_centre_id', $centre->id)->oldest()->get()->map(fn (Screen $s): array => ['id' => $s->id, 'name' => (string) $s->name, 'on' => $s->seen_at?->gt(now()->subMinutes(2)) ?? false])->all());
    }

    private static function mark(string $text): string
    {
        return hash_hmac('sha256', $text, config()->string('app.key'));
    }
}
