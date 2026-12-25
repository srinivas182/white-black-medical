<?php

declare(strict_types=1);

namespace App\Calls;

use App\Diary\Visit;
use App\Diary\VisitState;
use RuntimeException;

/** The numbers and words in packages/domain/room.json. The screens read the same file. */
final class RoomRules
{
    /** Who has not asked for the page this long is not there. The page asks every few seconds. */
    public const int THERE_SECONDS = 25;

    /** @var array<string, mixed>|null */
    private ?array $all = null;

    public function number(string $key): int
    {
        return (int) ($this->all()[$key] ?? throw new RuntimeException("There is no {$key}."));
    }

    /** @return list<string> */
    public function keys(string $list): array
    {
        return array_map(strval(...), array_keys((array) $this->all()[$list]));
    }

    public function title(string $list, string $key): string
    {
        $found = $this->all()[$list][$key];

        return is_array($found) ? $found['title'] : $found;
    }

    public static function isOnline(Visit $visit): bool
    {
        return $visit->service->kind === 'video';
    }

    /** From half an hour before, until two hours after the end. While a visit runs it never closes. */
    public function isOpen(Visit $visit): bool
    {
        return in_array($visit->state, [VisitState::Booked, VisitState::Arrived, VisitState::Inside], true)
            && now()->gte($visit->starts_at->copy()->subMinutes($this->number('opensMinutes')))
            && ($visit->state === VisitState::Inside || now()->lt($visit->ends_at->copy()->addHours($this->number('closesHours'))));
    }

    /** @return array<string, mixed> */
    private function all(): array
    {
        return $this->all ??= json_decode((string) file_get_contents(base_path('../../packages/domain/room.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
