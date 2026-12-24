<?php

declare(strict_types=1);

namespace App\Joining;

use App\Access\RoleBook;
use App\Centres\Centre;
use App\Identity\HqMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class JoinReport
{
    private const string ZONE = 'Africa/Johannesburg';

    public function __construct(private RoleBook $roles) {}

    /** @return array<string, mixed> */
    public function overview(bool $all): array
    {
        $month = now()->subDays(30);
        $stages = JoinRequest::query()->toBase()->selectRaw('stage, count(*) as n, count(*) filter (where decided_at >= ?) as recent', [$month])->groupBy('stage')->get()->keyBy('stage');
        $days = JoinRequest::query()->toBase()->where('decided_at', '>=', $month)->selectRaw('avg(extract(epoch from decided_at - created_at)) / 86400 as d')->value('d');
        $weeks = array_map(fn (int $back): Carbon => now(self::ZONE)->startOfWeek()->subWeeks($back), range(7, 0));
        $asked = JoinRequest::query()->where('created_at', '>=', $weeks[0])->pluck('created_at');
        $perPackage = JoinRequest::query()->toBase()->selectRaw('package, count(*) as n')->groupBy('package')->pluck('n', 'package');

        return [
            'all' => $all,
            'requests' => JoinRequest::query()->when(! $all, fn ($q) => $q->whereIn('stage', JoinRequest::OPEN))->orderBy('created_at', $all ? 'desc' : 'asc')->limit(50)->get()->map($this->line(...))->all(),
            'numbers' => [
                'new' => (int) ($stages->get('new')->n ?? 0), 'checking' => (int) ($stages->get('checking')->n ?? 0),
                'approved' => (int) ($stages->get('approved')->recent ?? 0), 'refused' => (int) ($stages->get('refused')->recent ?? 0),
                'days' => $days === null ? null : round((float) $days, 1),
            ],
            'weeks' => ['labels' => array_map(fn (Carbon $w): string => $w->format('j M'), $weeks), 'values' => array_map(fn (Carbon $w): int => $asked->filter(fn (Carbon $c): bool => $c->betweenIncluded($w, $w->copy()->endOfWeek()))->count(), $weeks)],
            'packages' => array_map(fn (array $p): array => ['name' => $p['title'], 'value' => (int) ($perPackage[$p['key']] ?? 0)], $this->roles->packages()),
        ];
    }

    /** @return array<string, mixed> */
    public function line(JoinRequest $r): array
    {
        return [
            'id' => $r->id, 'number' => $r->number, 'centre' => $r->centre_name, 'town' => $r->town, 'package' => $this->roles->packageTitle($r->package), 'stage' => $r->stage,
            'checks' => count($r->checks), 'asked' => $r->created_at->setTimezone(self::ZONE)->format('j M Y'), 'waiting' => (int) $r->created_at->diffInDays($r->decided_at ?? now()),
        ];
    }

    /** @return array<string, mixed> */
    public function full(JoinRequest $r): array
    {
        $centre = $r->opened_centre_id === null ? null : Centre::query()->find($r->opened_centre_id);

        return [
            ...$this->line($r),
            'done' => $r->checks, 'practiceNumber' => $r->practice_number, 'contact' => $r->contact_name, 'phone' => $r->phone, 'reason' => $r->reason,
            'handledBy' => $r->handled_by === null ? null : HqMember::query()->find($r->handled_by)?->name,
            'sameName' => $r->isOpen() && Centre::query()->whereRaw('lower(name) = lower(?)', [$r->centre_name])->exists(),
            'before' => JoinRequest::query()->where('phone_index', $r->phone_index)->whereKeyNot($r->id)->count(),
            'message' => match ($r->stage) {
                'approved' => "Good news, {$r->contact_name}. ".($centre->name ?? $r->centre_name).' is open on Black and White Medicals. Sign in with this phone number within 7 days.',
                'refused' => "Hello {$r->contact_name}. We cannot open {$r->centre_name} yet. Reason: {$r->reason}",
                default => null,
            },
            'log' => DB::table('hq_activities')->whereRaw("details->>'request' = ?", [$r->id])->orderByDesc('id')->limit(50)->get()->map(fn (object $a): array => [
                'id' => $a->id, 'actor' => $a->actor, 'action' => $a->action, 'check' => json_decode((string) $a->details, true)['check'] ?? null, 'at' => Carbon::parse($a->created_at)->setTimezone(self::ZONE)->format('j M, H:i'),
            ])->all(),
        ];
    }
}
