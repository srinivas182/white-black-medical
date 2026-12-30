<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\BeforeOperation\MyOperation;
use App\Centres\Workplaces;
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
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MeController extends Controller
{
    public function people(Request $request, Family $family, OwnRecords $records, MyResults $results): JsonResponse
    {
        return response()->json(['results' => $results->news($this->account($request)), 'stay' => app(MyStays::class)->waits($this->account($request)), 'implants' => app(MyImplants::class)->many($this->account($request)), 'operation' => app(MyOperation::class)->waits($this->account($request)), 'goingHome' => app(MyGoingHome::class)->fresh($this->account($request)), 'hospital' => app(MyHospital::class)->button($this->account($request)), 'stayNow' => app(MyStays::class)->now($this->account($request)), 'says' => app(MySays::class)->news($this->account($request)), 'hospitalDay' => app(MyHospitalDay::class)->now($this->account($request)), 'medicineLists' => app(MyMedicines::class)->many($this->account($request)), 'inside' => app(MyFamilyNews::class)->now($this->account($request)), 'cards' => app(Cards::class)->count($this->account($request)), 'money' => app(MyMoney::class)->waits($this->account($request)), 'people' => $family->list($this->account($request)), 'records' => $records->count($this->account($request)), 'asked' => Share::waiting($this->account($request))]);
    }

    public function add(PersonRequest $request, Family $family): JsonResponse
    {
        $family->add($this->account($request), $request->person());

        return response()->json(['people' => $family->list($this->account($request))], 201);
    }

    public function correct(PersonRequest $request, string $person, Family $family): JsonResponse
    {
        $family->correct($this->account($request), $person, $request->person());

        return response()->json(['people' => $family->list($this->account($request))]);
    }

    public function places(Request $request, Workplaces $places): JsonResponse
    {
        return response()->json(['places' => $places->of($this->account($request)), 'ended' => $places->ended($this->account($request))]);
    }
}
