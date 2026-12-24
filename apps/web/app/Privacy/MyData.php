<?php

declare(strict_types=1);

namespace App\Privacy;

use App\Booking\PatientDesk;
use App\Centres\Workplaces;
use App\Identity\Account;
use App\Identity\Person;
use App\Joining\Joining;
use App\Refusal;
use Illuminate\Support\Facades\RateLimiter;

/** Everything the platform keeps about an account. New tables with data of a person are added here in the same sprint. */
final readonly class MyData
{
    public function __construct(private ConsentBook $consents, private AccountEvents $events, private Workplaces $workplaces, private Joining $joining, private PatientDesk $visits) {}

    /** @return array<string, mixed> */
    public function collect(Account $account): array
    {
        $limit = "my-data:{$account->id}";

        if (RateLimiter::tooManyAttempts($limit, 5)) {
            throw new Refusal('You downloaded your data five times today. Try again tomorrow.');
        }

        RateLimiter::hit($limit, 86_400);
        $this->events->add($account, 'download');
        $titles = array_column($this->consents->purposes(), 'title', 'key');
        $people = $account->people()->oldest()->get();
        $names = $people->mapWithKeys(fn (Person $p): array => [$p->id => "{$p->first_name} {$p->last_name}"]);

        return [
            'made' => now('Africa/Johannesburg')->format('Y-m-d H:i'),
            'phone' => $account->phone,
            'people' => $people->map(fn (Person $p): array => ['name' => $names[$p->id], 'birth_date' => $p->birth_date, 'relation' => $p->relation])->all(),
            'answers' => Consent::query()->whereIn('person_id', $people->modelKeys())->oldest('id')->get()->map(fn (Consent $c): array => [
                'person' => $names[$c->person_id], 'question' => $titles[$c->purpose] ?? $c->purpose, 'answer' => $c->answer ? 'yes' : 'no', 'words' => $c->text_version, 'at' => $c->created_at->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i'),
            ])->all(),
            'workplaces' => array_column($this->workplaces->of($account), 'name'),
            'requests' => $this->joining->of($account),
            'visits' => $this->visits->export($account),
            'centre_files' => 'A medical centre keeps its own file of its patients, with their visits and bills. Here you find only the visits that you see in your account. Ask the centre for a copy of the file.',
            'history' => array_map(fn (array $e): array => ['at' => $e['at'], 'what' => $e['text']], $this->events->latest($account, 5000)),
        ];
    }
}
