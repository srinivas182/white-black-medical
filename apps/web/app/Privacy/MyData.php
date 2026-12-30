<?php

declare(strict_types=1);

namespace App\Privacy;

use App\BeforeOperation\MyOperation;
use App\Booking\PatientDesk;
use App\Centres\Workplaces;
use App\Country\Country;
use App\Employers\MyWork;
use App\Exchange\ExchangeReport;
use App\FamilySays\MySays;
use App\GoingHome\MyGoingHome;
use App\HomeCare\HomeCare;
use App\HospitalDay\MyHospitalDay;
use App\Identity\Account;
use App\Identity\Person;
use App\Inspections\InspectionReport;
use App\Joining\Joining;
use App\LastDays\MyWords;
use App\Monitors\MyNumbers;
use App\OwnPart\MyMoney;
use App\Passport\OwnRecord;
use App\Passport\Paper;
use App\Passport\Papers;
use App\Passport\Passport;
use App\Plain\MyResults;
use App\Refusal;
use App\Sharing\ShareReport;
use App\Specialists\MyTreatment;
use App\StayMedicines\MyMedicines;
use App\Theatre\MyYes;
use App\TheatreStock\MyImplants;
use App\Trips\Cards;
use App\Wards\MyFamilyNews;
use App\Wards\MyStays;
use Illuminate\Support\Facades\RateLimiter;

/** Everything the platform keeps about an account. New tables with data of a person are added here in the same sprint. */
final readonly class MyData
{
    private const int PICTURES_BYTES = 15_000_000;

    public function __construct(private ConsentBook $consents, private AccountEvents $events, private Workplaces $workplaces, private Joining $joining, private PatientDesk $visits, private Passport $passport, private Papers $papers, private ShareReport $shares) {}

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
        $people = $account->people()->oldest()->orderBy('id')->get();
        $names = $people->mapWithKeys(fn (Person $p): array => [$p->id => "{$p->first_name} {$p->last_name}"]);

        return [
            'made' => now(Country::zone())->format('Y-m-d H:i'),
            'phone' => $account->phone,
            'people' => $people->map(fn (Person $p): array => ['name' => $names[$p->id], 'birth_date' => $p->birth_date, 'relation' => $p->relation])->all(),
            'answers' => Consent::query()->whereIn('person_id', $people->modelKeys())->oldest('id')->get()->map(fn (Consent $c): array => [
                'person' => $names[$c->person_id], 'question' => $titles[$c->purpose] ?? $c->purpose, 'answer' => $c->answer ? 'yes' : 'no', 'words' => $c->text_version, 'at' => $c->created_at->setTimezone(Country::zone())->format('Y-m-d H:i'),
            ])->all(),
            'workplaces' => array_column($this->workplaces->of($account), 'name'),
            'requests' => $this->joining->of($account),
            'visits' => $this->visits->export($account),
            'passport' => $people->map(fn (Person $p): array => $this->passportOf($p, $names[$p->id]))->all(),
            'workPapers' => array_map(fn (array $r): array => array_diff_key($r, ['id' => 0, 'link' => 0, 'workerId' => 0]), app(MyWork::class)->page($account)['rows']),
            'systems' => array_map(fn (array $r): array => array_diff_key($r, ['id' => 0, 'link' => 0]), app(ExchangeReport::class)->mine($account)['rows']),
            'inspectors' => array_map(fn (array $r): array => array_diff_key($r, ['id' => 0]), app(InspectionReport::class)->mine($account)['rows']),
            'shared' => array_map(fn (array $s): array => array_diff_key($s, ['id' => 0, 'person' => 0]), $this->shares->all($account)),
            'treatment' => array_diff_key(app(MyTreatment::class)->page($account), ['today' => 0, 'lateDays' => 0, 'emergency' => 0]),
            'results' => app(MyResults::class)->export($account),
            'bills' => array_map(fn (array $r): array => array_diff_key($r, ['link' => 0, 'id' => 0, 'online' => 0, 'answered' => 0, 'decide' => 0]), app(MyMoney::class)->page($account)['rows']),
            'pictures' => array_map(fn (array $r): array => array_diff_key($r, ['link' => 0, 'id' => 0, 'fresh' => 0]), app(MyResults::class)->page($account)['pictures']),
            'emergency_cards' => app(Cards::class)->export($account),
            'hospital' => app(MyStays::class)->export($account), 'costs_of_a_stay_now' => app(MyStays::class)->page($account)['now'], 'medicine_lists_of_a_stay' => app(MyMedicines::class)->export($account), 'implants' => app(MyImplants::class)->page($account)['rows'], 'wishes_in_hospital' => app(MyWords::class)->export($account), 'numbers_of_monitors' => app(MyNumbers::class)->export($account), 'operations' => app(MyYes::class)->export($account), 'going_home' => app(MyGoingHome::class)->export($account), 'before_an_operation' => app(MyOperation::class)->export($account), 'day_in_hospital' => app(MyHospitalDay::class)->export($account), 'news_for_the_family' => app(MyFamilyNews::class)->export($account),
            'told_how_it_was' => app(MySays::class)->export($account),
            'help_at_home' => app(HomeCare::class)->export($account),
            'papers' => $this->papersOf($people->modelKeys(), $names->all()),
            'centre_files' => 'A medical centre keeps its own file of its patients, with their visits, care and bills. Here you find only what you see in your account. Ask the centre for a copy of the file.',
            'history' => array_map(fn (array $e): array => ['at' => $e['at'], 'what' => $e['text']], $this->events->latest($account, 5000)),
        ];
    }

    /** @return array<string, mixed> */
    private function passportOf(Person $person, string $name): array
    {
        $own = OwnRecord::query()->where('person_id', $person->id)->oldest()->get();
        $care = array_filter($this->passport->story($person)['entries'], fn (array $e): bool => in_array($e['kind'], ['vitals', 'treatment', 'note'], true));

        return [
            'person' => $name,
            'medicines' => array_values($own->where('kind', 'medicine')->map(fn (OwnRecord $r): array => [...$r->details, 'stopped' => $r->ended_on])->all()),
            'allergies' => array_values($own->where('kind', 'allergy')->map(fn (OwnRecord $r): array => $r->details)->all()),
            'care' => array_values(array_map(fn (array $e): array => ['at' => $e['at'], 'centre' => $e['centre'], 'by' => $e['by'], 'what' => $e['title'], 'values' => (array) $e['values'], 'used' => $e['items'], 'words' => array_map(fn (array $p): string => "{$p['title']}: {$p['text']}", $e['parts'] ?? [])], $care)),
        ];
    }

    /**
     * The newest pictures are inside the file, as long as it stays small enough to open on a phone.
     *
     * @param  array<int, mixed>  $personIds
     * @param  array<string, string>  $names
     * @return list<array{person: string, day: string, title: string, kind: string, picture: ?string}>
     */
    private function papersOf(array $personIds, array $names): array
    {
        $room = self::PICTURES_BYTES;

        return array_values(Paper::query()->whereIn('person_id', $personIds)->orderByDesc('day')->get()->map(function (Paper $p) use (&$room, $names): array {
            $room -= $p->bytes;

            return ['person' => $names[$p->person_id], 'day' => $p->day, 'title' => $p->title, 'kind' => $p->kind, 'picture' => $room < 0 ? null : 'data:image/jpeg;base64,'.base64_encode($this->papers->read($p))];
        })->all());
    }
}
