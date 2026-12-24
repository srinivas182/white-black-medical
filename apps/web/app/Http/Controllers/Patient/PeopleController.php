<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Identity\Person;
use App\Refusal;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The people under one phone number: yourself, your children, your parents. */
final class PeopleController extends Controller
{
    private const int MOST = 12;

    public function index(Request $request): Response
    {
        $account = $this->account($request);

        return Inertia::render('Me', [
            'people' => $account->people()->oldest()->get()->map(fn (Person $p): array => [
                'id' => $p->id,
                'name' => "{$p->first_name} {$p->last_name}",
                'age' => Carbon::parse($p->birth_date)->age,
                'relation' => $p->relation,
            ])->all(),
            'worksSomewhere' => $account->hqMember()->exists() || DB::table('workplaces')->where('account_id', $account->id)->exists(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after:1900-01-01'],
            'relation' => ['required', Rule::in(['self', 'child', 'parent', 'partner', 'other'])],
        ], [
            'first_name.*' => 'Type the first name.',
            'last_name.*' => 'Type the last name.',
            'birth_date.*' => 'Choose the birth date. It cannot be in the future.',
            'relation.*' => 'Choose who this is.',
        ]);

        $people = $this->account($request)->people();
        $now = $people->get();

        if ($data['relation'] === 'self' && $now->contains('relation', 'self')) {
            throw new Refusal('You are already in the list.');
        }

        if ($now->count() >= self::MOST) {
            throw new Refusal('One phone number can hold '.self::MOST.' people.');
        }

        $same = $now->contains(fn (Person $p): bool => $p->birth_date === $data['birth_date']
            && mb_strtolower("{$p->first_name} {$p->last_name}") === mb_strtolower("{$data['first_name']} {$data['last_name']}"));

        if ($same) {
            throw new Refusal('This person is already in the list.');
        }

        $people->create($data);

        return to_route('me')->with('message', $this->done("{$data['first_name']} is added", 'You can add another person at any time.'));
    }
}
