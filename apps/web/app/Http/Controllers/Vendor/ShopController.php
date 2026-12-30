<?php

declare(strict_types=1);

namespace App\Http\Controllers\Vendor;

use App\Country\Country;
use App\Http\Requests\VendorRequest;
use App\Identity\Phone;
use App\LocalMoney\FirstVendor;
use App\Service\ServiceDesk;
use App\Shop\Branch;
use App\Shop\Licences;
use App\Shop\StoreRules;
use App\Shop\VendorMember;
use App\Shop\Vendors;
use App\Shop\VendorTeam;
use App\Updates\Updates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Plain;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** The first page, the company, the licences and the team of a vendor. */
final class ShopController extends VendorController
{
    public function home(Request $request): Response
    {
        return Inertia::render('vendor/Home', [...$this->frame($request), ...$this->report->home($this->vendor($request)), 'first' => app(FirstVendor::class)->own($this->vendor($request))]);
    }

    public function company(Request $request): Response
    {
        return Inertia::render('vendor/Company', [...$this->frame($request), 'company' => $this->report->company($this->vendor($request)), 'pace' => $this->vendor($request)->news_pace]);
    }

    public function saveCompany(VendorRequest $request, Vendors $vendors): RedirectResponse
    {
        $this->admin($request);
        $again = $this->vendor($request)->stage === 'refused';
        $vendors->update($this->vendor($request), [...$request->company(), 'about' => $request->string('about')->trim()->toString(), 'return_days' => $request->integer('return_days')], $this->me($request));

        return to_route('vendor.company')->with('message', $again ? $this->done('We look at it again', 'You get a message when we have answered.') : $this->done('Saved', 'Centres see it at once when your shop is open.'));
    }

    /** How early this vendor gets new functions. */
    public function pace(Request $request): RedirectResponse
    {
        $this->admin($request);
        $this->vendor($request)->update(['news_pace' => $request->validate(['pace' => ['required', 'in:first,normal,last']], ['pace.*' => 'Choose one.'])['pace']]);

        return to_route('vendor.company')->with('message', $this->done('Saved', 'It counts from the next update on.'));
    }

    public function licences(Request $request, StoreRules $rules): Response
    {
        return Inertia::render('vendor/Licences', [...$this->frame($request), 'licences' => $this->report->licences($this->vendor($request)), 'kinds' => array_map(fn (array $l): array => ['key' => $l['key'], 'title' => $l['title'], 'from' => $l['from']], $rules->licences())]);
    }

    public function addLicence(Request $request, Licences $licences, StoreRules $rules): RedirectResponse
    {
        $this->admin($request);
        $today = now(Country::zone());
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_column($rules->licences(), 'key'))], 'number' => ['required', 'string', 'max:60', 'regex:/[0-9]/'],
            'ends' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(), 'before:'.$today->copy()->addYears(20)->toDateString()], 'picture' => ['required', 'file', 'max:6144'],
        ], ['kind.*' => 'Choose which licence it is.', 'number.*' => 'Type the number on the licence.', 'ends.*' => 'Type the last day of the licence. It cannot be in the past.', 'picture.required' => 'Take or choose a photo of the licence.', 'picture.*' => 'This photo is too large. Take it again a bit smaller.']);
        $file = $request->file('picture');
        $licences->add($this->vendor($request), $data['kind'], trim($data['number']), $data['ends'], $file instanceof UploadedFile ? (string) $file->getContent() : '', $this->me($request));

        return to_route('vendor.licences')->with('message', $this->done('We have your licence', 'We look it up now. You get a message with the answer.'));
    }

    public function licencePicture(Request $request, string $licence, Licences $licences): Plain
    {
        return self::jpg($licences->picture($this->vendor($request)->licences()->findOrFail($licence)));
    }

    public function team(Request $request): Response
    {
        $this->admin($request);

        return Inertia::render('vendor/Team', [...$this->frame($request), 'team' => $this->report->team($this->vendor($request)), 'branches' => $this->vendor($request)->branches()->get(['id', 'name', 'vendor_id'])->map(fn (Branch $b): array => ['id' => $b->id, 'name' => $b->name])->values()->all()]);
    }

    public function invite(Request $request, VendorTeam $team): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:120', 'regex:/\p{L}/u'], 'phone' => ['required', 'string', 'max:30'], 'role' => ['nullable', Rule::in([VendorMember::ADMIN, VendorMember::STAFF, VendorMember::SALES, VendorMember::RETURNS])], 'admin' => ['required_without:role', 'boolean'], 'branch' => ['nullable', 'uuid']], ['name.*' => 'Type the name.', 'phone.*' => 'Type the phone number.']);

        try {
            $phone = Phone::from($data['phone'], config()->string('platform.country'));
        } catch (InvalidArgumentException) {
            return back()->withErrors(['phone' => 'Check the number. '.Phone::hint()]);
        }

        // A page that was open before this release sends only "admin".
        $role = $data['role'] ?? (($data['admin'] ?? false) ? VendorMember::ADMIN : VendorMember::STAFF);
        in_array($role, [VendorMember::SALES, VendorMember::RETURNS], true) && abort_unless(app(Updates::class)->has(ServiceDesk::UPDATE, $this->vendor($request)), 404);
        $branch = $role !== VendorMember::STAFF || ! isset($data['branch']) ? null : $this->vendor($request)->branches()->findOrFail((string) $data['branch']);
        $team->invite($this->vendor($request), $phone, trim($data['name']), $branch !== null ? VendorMember::BRANCH : $role, $this->me($request), $branch);

        return to_route('vendor.team')->with('message', $this->done('Invited', 'They have 7 days to sign in with this phone number.'));
    }

    public function stop(Request $request, string $member, VendorTeam $team): RedirectResponse
    {
        $this->admin($request);
        $team->stop($this->vendor($request), $member, $this->me($request));

        return to_route('vendor.team')->with('message', $this->done('Access stopped', 'It ended at once, on every device.'));
    }

    public static function jpg(string $picture): Plain
    {
        return response($picture, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'no-store, private', 'Content-Disposition' => 'inline; filename="licence.jpg"']);
    }
}
