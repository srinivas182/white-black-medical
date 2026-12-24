<?php

declare(strict_types=1);

namespace App\Shop;

use App\Country\Country;
use App\Files\SafePicture;
use App\Identity\HqMember;
use App\Messages\Messenger;
use App\Refusal;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Licences with their last day. The day after it, the products that need it are gone from the store by themselves. */
final readonly class Licences
{
    /** Reminders, in days before the end. */
    public const array REMIND = [60, 30, 7];

    private const int WAITING = 5;

    public function __construct(private VendorLog $log, private Vendors $vendors, private StringEncrypter $lock, private Messenger $messenger) {}

    public function add(Vendor $vendor, string $kind, string $number, string $endsOn, string $file, VendorMember $by): Licence
    {
        $picture = SafePicture::open($file, 200)->within(2000, 2000)->jpg();

        return DB::transaction(function () use ($vendor, $kind, $number, $endsOn, $picture, $by): Licence {
            Vendor::query()->lockForUpdate()->findOrFail($vendor->id);

            if ($vendor->licences()->where('stage', 'waiting')->count() >= self::WAITING) {
                throw new Refusal('Your last licences are still being checked. Wait for the answer first.');
            }

            $licence = Licence::create(['vendor_id' => $vendor->id, 'kind' => $kind, 'number' => $number, 'ends_on' => $endsOn]);
            $this->log->add($vendor->id, $by, 'licence.added', ['kind' => $kind, 'number' => $number]);
            $this->disk()->put($licence->path(), $this->lock->encryptString($picture)) || throw new RuntimeException('The licence could not be stored.');

            return $licence;
        });
    }

    /** @return string The JPG */
    public function picture(Licence $licence): string
    {
        return $this->lock->decryptString((string) $this->disk()->get($licence->path()));
    }

    public function decide(Licence $licence, bool $yes, ?string $reason, HqMember $by): void
    {
        $this->vendors->notOwn($licence->vendor, $by);
        $licence = Licence::query()->with('vendor')->lockForUpdate()->findOrFail($licence->id);

        if ($licence->stage !== 'waiting') {
            throw new Refusal('Somebody has answered this licence already.');
        }

        if ($yes && $licence->ends_on < Country::of($licence->vendor->country)->today()->toDateString()) {
            throw new Refusal('This licence has ended. Say no, and ask for the new one.');
        }

        $licence->update(['stage' => $yes ? 'approved' : 'refused', 'reason' => $yes ? null : $reason, 'decided_at' => now()]);
        $this->log->add($licence->vendor_id, $by, $yes ? 'licence.approved' : 'licence.refused', ['kind' => $licence->kind, 'number' => $licence->number]);
        $this->vendors->tell($licence->vendor);
    }

    /** Called by the scheduler each morning. One message per step, also when a day was missed. Nothing when a newer licence is there. */
    public function remind(): int
    {
        $sent = 0;

        foreach (Licence::query()->with('vendor')->where('stage', 'approved')->whereHas('vendor', fn ($q) => $q->where('stage', 'active'))->where('ends_on', '<=', now()->addDays(max(self::REMIND) + 1)->toDateString())->lazyById(200) as $licence) {
            $today = Country::of($licence->vendor->country)->today()->toDateString();
            $left = (int) Carbon::parse($today)->diffInDays(Carbon::parse($licence->ends_on), false);
            $steps = array_filter(self::REMIND, fn (int $d): bool => $left <= $d);

            if ($left < 0 || $steps === [] || ($licence->reminded !== null && $licence->reminded <= min($steps)) || $this->hasNewer($licence)) {
                continue;
            }

            foreach ($licence->vendor->members()->where(['status' => 'active', 'role' => VendorMember::ADMIN])->get() as $member) {
                $this->messenger->fromHq('licence_ends', ['centre' => $licence->vendor->name, 'day' => Carbon::parse($licence->ends_on)->format('j F Y'), 'link' => route('sign-in')], $member->phone, "vendor:{$licence->vendor_id}");
                $sent++;
            }

            $licence->update(['reminded' => min($steps)]);
        }

        return $sent;
    }

    private function hasNewer(Licence $licence): bool
    {
        return Licence::query()->where(['vendor_id' => $licence->vendor_id, 'kind' => $licence->kind, 'stage' => 'approved'])->where('ends_on', '>', $licence->ends_on)->exists();
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
