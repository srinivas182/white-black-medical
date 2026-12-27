<?php

declare(strict_types=1);

namespace App\Checks;

use App\Centres\StaffMember;
use App\Refusal;

/** Words that many people read, or an inspector. We know the names of the team, of others a person has to think. */
final readonly class Names
{
    /** @param  list<string>  $more  Other names that may not stand there */
    public static function none(string $text, array $more = []): void
    {
        foreach ([...StaffMember::query()->pluck('name')->all(), ...$more] as $name) {
            $name = trim((string) preg_replace('/^(Dr|Prof|Sr|Sister|Mr|Mrs|Ms)\.? /i', '', (string) $name));

            if (mb_strlen($name) > 2 && preg_match('/(?<!\pL)'.preg_quote($name, '/').'(?!\pL)/iu', $text) === 1) {
                throw new Refusal("The name {$name} stands in it. Write it without names: what happened, not who.");
            }
        }
    }
}
