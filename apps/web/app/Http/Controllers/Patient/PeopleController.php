<?php

declare(strict_types=1);

namespace App\Http\Controllers\Patient;

use App\BeforeOperation\MyOperation;
use App\Booking\PatientDesk;
use App\FamilySays\MySays;
use App\GoingHome\MyGoingHome;
use App\HospitalApp\MyHospital;
use App\HospitalDay\MyHospitalDay;
use App\Http\Controllers\Controller;
use App\Http\Requests\PersonRequest;
use App\Identity\Family;
use App\OwnPart\MyMoney;
use App\Passport\OwnRecords;
use App\Plain\MyResults;
use App\Sharing\Share;
use App\StayMedicines\MyMedicines;
use App\TheatreStock\MyImplants;
use App\Trips\Cards;
use App\Wards\MyFamilyNews;
use App\Wards\MyStays;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PeopleController extends Controller
{
    public function index(Request $request, Family $family, PatientDesk $desk, OwnRecords $records, MyResults $results): Response
    {
        return Inertia::render('Me', ['results' => $results->news($this->account($request)), 'stay' => app(MyStays::class)->waits($this->account($request)), 'implants' => app(MyImplants::class)->many($this->account($request)), 'operation' => app(MyOperation::class)->waits($this->account($request)), 'goingHome' => app(MyGoingHome::class)->fresh($this->account($request)), 'hospital' => app(MyHospital::class)->button($this->account($request)), 'stayNow' => app(MyStays::class)->now($this->account($request)), 'says' => app(MySays::class)->news($this->account($request)), 'hospitalDay' => app(MyHospitalDay::class)->now($this->account($request)), 'medicineLists' => app(MyMedicines::class)->many($this->account($request)), 'inside' => app(MyFamilyNews::class)->now($this->account($request)), 'cards' => app(Cards::class)->count($this->account($request)), 'money' => app(MyMoney::class)->waits($this->account($request)), 'people' => $family->list($this->account($request)), 'visits' => $desk->visits($this->account($request))['next'], 'asked' => Share::waiting($this->account($request)), 'records' => $records->count($this->account($request))]);
    }

    public function store(PersonRequest $request, Family $family): RedirectResponse
    {
        $person = $family->add($this->account($request), $request->person());

        return to_route('me')->with('message', $this->done("{$person->first_name} is added", 'You can add another person at any time.'));
    }

    public function update(PersonRequest $request, string $person, Family $family): RedirectResponse
    {
        $saved = $family->correct($this->account($request), $person, $request->person());

        return to_route('me')->with('message', $this->done("{$saved->first_name} is saved", 'The correction is in your history.'));
    }
}
