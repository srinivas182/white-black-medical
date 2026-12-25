<?php

declare(strict_types=1);

namespace App\Http\Controllers\Centre;

use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Somebody says how a new function works. HQ reads it with the name of the centre, not of the person. */
final class VoiceController extends CentreController
{
    public function __invoke(Request $request, string $update, Updates $updates): RedirectResponse
    {
        abort_unless($updates->has($update, $this->centre($request)), 404);
        $data = $request->validate(['good' => ['required', 'boolean'], 'words' => ['nullable', 'required_if:good,false,0', 'string', 'min:5', 'max:300']], ['words.*' => 'Say in a few words what is wrong. Never the name of a patient.']);
        $good = (bool) $data['good'];
        $where = ['update_key' => $update, 'for_centre_id' => $this->centre($request)->id, 'staff_member_id' => $this->me($request)->id];
        DB::table('update_voices')->updateOrInsert($where, fn (bool $there): array => [...($there ? [] : ['id' => Str::uuid7()->toString(), 'created_at' => now()]), 'good' => $good, 'words' => $data['words'] ?? null, 'updated_at' => now()]);

        return back()->with('message', $good ? $this->done('Thank you', 'That helps us to give it to others.') : $this->done('Thank you, we look at it', 'When a second centre says the same, nobody new gets it until we have looked.'));
    }
}
