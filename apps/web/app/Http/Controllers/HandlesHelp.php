<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Asker;
use App\Support\HelpDesk;
use App\Support\HelpReport;
use App\Support\HelpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Asking HQ for help: the same steps for centres, vendors and patients, on the website and in the apps. */
trait HandlesHelp
{
    abstract protected function asker(Request $request): Asker;

    /** @return array<string, mixed> */
    protected function helpPage(Request $request, ?string $id = null): array
    {
        $by = $this->asker($request);
        $report = app(HelpReport::class);
        $thread = null;

        if ($id !== null) {
            $found = $by->requests()->findOrFail($id);
            app(HelpDesk::class)->read($by, $found);
            $thread = $report->thread($found);
        }

        return [...$report->mine($by), 'thread' => $thread];
    }

    protected function askHelp(Request $request): HelpRequest
    {
        $by = $this->asker($request);
        $data = $request->validate([
            'topic' => ['required', Rule::in(array_keys(app(HelpReport::class)->topics($by->kind)))], 'words' => ['required', 'string', 'min:5', 'max:2000'],
            'urgent' => ['boolean'], 'page' => ['nullable', 'string', 'max:120', 'regex:~^/[a-z/-]*$~'],
        ], ['topic.*' => 'Choose what it is about.', 'words.*' => 'Write in a few words what you need, up to 2,000 letters.']);

        return app(HelpDesk::class)->ask($by, $data['topic'], trim($data['words']), (bool) ($data['urgent'] ?? false), $data['page'] ?? null);
    }

    protected function replyHelp(Request $request, string $id): void
    {
        $by = $this->asker($request);
        $words = $request->validate(['words' => ['required', 'string', 'max:2000']], ['words.*' => 'Write a few words, up to 2,000 letters.'])['words'];
        DB::transaction(fn () => app(HelpDesk::class)->reply($by, $by->requests()->findOrFail($id), trim($words)));
    }

    protected function closeHelp(Request $request, string $id): void
    {
        app(HelpDesk::class)->done($this->asker($request)->requests()->findOrFail($id));
    }
}
