<?php

declare(strict_types=1);

namespace App\Lab;

use App\Scripts\ScriptCode;
use Illuminate\Support\Facades\DB;

/** Codes on tubes and bags: ten letters and numbers that nobody mixes up. */
final readonly class LabCode
{
    public function __construct(private ScriptCode $codes) {}

    public function fresh(): string
    {
        return $this->codes->fresh();
    }

    /** For a bag that goes out: the laboratory opens it with this code, without an account. */
    public function door(LabBag $bag, int $days): void
    {
        DB::table('lab_doors')->insert(['fingerprint' => self::fingerprint($bag->code), 'for_centre_id' => $bag->getAttribute('centre_id'), 'bag_id' => $bag->id, 'ends_at' => now()->addDays($days)]);
    }

    /** @return ?array{centre: string, bag: string} */
    public static function find(string $typed): ?array
    {
        $found = DB::table('lab_doors')->where('fingerprint', self::fingerprint($typed))->where('ends_at', '>', now())->first();

        return $found === null ? null : ['centre' => (string) $found->for_centre_id, 'bag' => (string) $found->bag_id];
    }

    public static function fingerprint(string $code): string
    {
        return hash_hmac('sha256', 'bag:'.ScriptCode::plain($code), config()->string('app.key'));
    }
}
