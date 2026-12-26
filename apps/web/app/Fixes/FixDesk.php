<?php

declare(strict_types=1);

namespace App\Fixes;

use App\Activity\ActivityLog;
use App\Identity\HqMember;
use App\Refusal;
use App\Support\HelpDesk;
use App\Support\HelpRequest;
use Illuminate\Support\Facades\DB;

/** People ask in one place, Help. HQ puts the same questions together, and everybody who asked hears the end. */
final readonly class FixDesk
{
    public function __construct(private HelpDesk $help, private ActivityLog $log) {}

    public function add(string $title, string $kind, string $harm, string $key, HqMember $by): Fix
    {
        return DB::transaction(function () use ($title, $kind, $harm, $key, $by): Fix {
            $fix = Fix::query()->createOrFirst(['key' => $key], ['title' => $title, 'kind' => $kind, 'harm' => $harm, 'by' => $by->name]);
            $fix->wasRecentlyCreated && $this->log->hq($by, 'fix.added', ['title' => $title]);

            return $fix->refresh();
        });
    }

    /** The question goes on the list, and the person who asked hears that. */
    public function link(HelpRequest $request, Fix $fix, HqMember $by): void
    {
        DB::transaction(function () use ($request, $fix, $by): void {
            $fix = $this->locked($fix);
            $request = HelpRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($request->fix_id === $fix->id) {
                return;
            }

            $request->fix_id !== null && throw new Refusal('This question is on the list already.');
            $fix->isOpen() || throw new Refusal('This one is finished. Did it come back? Then open it again first, under Fixes.');
            $request->forceFill(['fix_id' => $fix->id])->save();
            $this->help->answer($request, "Thank you for telling us. It is on our list now: {$fix->title}. You hear from us when it is finished.", false, $by);
        });
    }

    public function change(Fix $fix, string $title, string $kind, string $harm, bool $doing, HqMember $by): void
    {
        DB::transaction(function () use ($fix, $title, $kind, $harm, $doing, $by): void {
            $fix = $this->locked($fix);
            $fix->isOpen() || throw new Refusal('This one is finished. Open it again first.');
            $fix->update(['title' => $title, 'kind' => $kind, 'harm' => $harm, 'state' => $doing ? 'doing' : 'new']);
            $fix->wasChanged() && $this->log->hq($by, 'fix.changed', ['title' => $title]);
        });
    }

    /** Everybody who asked gets the words, once. Returns how many. */
    public function end(Fix $fix, bool $done, string $words, HqMember $by): int
    {
        return DB::transaction(function () use ($fix, $done, $words, $by): int {
            $fix = $this->locked($fix);
            $fix->isOpen() || throw new Refusal('This one is finished already.');
            $fix->update(['state' => $done ? 'done' : 'no', 'words' => $words, 'ended_at' => now()]);
            $asked = HelpRequest::query()->where('fix_id', $fix->id)->orderBy('number')->get();
            $asked->each(fn (HelpRequest $r) => $this->help->answer($r, $words, true, $by));
            $this->log->hq($by, $done ? 'fix.done' : 'fix.no', ['title' => $fix->title]);

            return $asked->count();
        });
    }

    public function again(Fix $fix, HqMember $by): void
    {
        DB::transaction(function () use ($fix, $by): void {
            $fix = $this->locked($fix);
            $fix->isOpen() && throw new Refusal('This one is open already.');
            $fix->update(['state' => 'doing', 'ended_at' => null, 'words' => null]);
            $this->log->hq($by, 'fix.again', ['title' => $fix->title]);
        });
    }

    private function locked(Fix $fix): Fix
    {
        return Fix::query()->lockForUpdate()->findOrFail($fix->id);
    }
}
