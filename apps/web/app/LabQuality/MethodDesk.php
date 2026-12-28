<?php

declare(strict_types=1);

namespace App\LabQuality;

use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Country\Country;
use App\Lab\LabTest;
use App\Refusal;
use Illuminate\Contracts\Encryption\StringEncrypter;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** Methods with versions. One person writes, another one approves, and everybody who does the test reads the new one. */
final readonly class MethodDesk
{
    public function __construct(private LabQualityRules $rules, private StringEncrypter $lock) {}

    /**
     * A draft can be changed. A version that was approved never is: this makes the next one.
     *
     * @param  list<string>  $tests
     * @param  'lab'|'policy'  $area
     * @param  list<string>  $roles  Who has to read a policy
     */
    public function save(?string $id, string $name, array $tests, string $words, string $changed, ?string $pdf, bool $keepPdf, StaffMember $me, string $area = 'lab', array $roles = []): LabMethodVersion
    {
        $known = LabTest::query()->whereKey($tests)->pluck('id')->map(fn (mixed $t): string => (string) $t)->all();
        $pdf !== null && ! str_starts_with($pdf, '%PDF-') && throw new Refusal('This is not a PDF. Save it as a PDF first.');

        return DB::transaction(function () use ($id, $name, $known, $words, $changed, $pdf, $keepPdf, $me, $area, $roles): LabMethodVersion {
            $method = $id === null ? new LabMethod(['area' => $area]) : self::of($area)->lockForUpdate()->findOrFail($id);
            $method->exists && ! $method->active && throw new Refusal('This one is not used any more.');
            $last = $method->exists ? LabMethodVersion::query()->where('method_id', $method->id)->latest('number')->first() : null;
            $method->fill(['name' => $name, 'test_ids' => array_values($known), 'roles' => $roles])->save();
            $draft = $last?->state === 'draft' ? $last : new LabMethodVersion(['method_id' => $method->id, 'number' => ($last->number ?? 0) + 1]);
            // The file of the version before can stay.
            $kept = $pdf === null && $keepPdf && $last?->pdf_print !== null ? $last : null;
            $words === '' && $pdf === null && $kept === null && throw new Refusal('Write it, or add it as a PDF.');
            $file = $pdf ?? ($kept === null ? null : $this->pdf($kept));
            $draft->fill(['words' => $words === '' ? null : $words, 'changed' => $changed === '' ? null : $changed, 'pdf_bytes' => $file === null ? null : strlen($file), 'pdf_print' => $file === null ? null : hash('sha256', $file), 'made_by' => $me->id])->save();
            // Last: when the disk fails, no line stays behind.
            $file === null || $this->disk()->put($draft->path(), $this->lock->encryptString($file)) || throw new RuntimeException('The file could not be stored.');

            return $draft;
        });
    }

    /** @param  ?string  $alone  Why nobody else approves it. Only a policy may have that */
    public function approve(string $version, string $seen, string $until, Centre $centre, StaffMember $me, string $area = 'lab', ?string $alone = null): LabMethodVersion
    {
        $today = Country::of($centre->country)->today()->toDateString();
        ($until <= $today || $until > Carbon::parse($today)->addMonths($this->rules->number('methodMonths'))->toDateString()) && throw new Refusal('Choose a day in the next 3 years. Then somebody looks at it again.');

        return DB::transaction(function () use ($version, $seen, $until, $me, $area, $alone): LabMethodVersion {
            $draft = self::version($version, $area);
            self::of($area)->lockForUpdate()->findOrFail($draft->method_id);
            $draft->refresh();
            $draft->state === 'draft' || throw new Refusal('This version is approved already.');
            hash_equals($draft->print(), $seen) || throw new Refusal('Somebody changed it after you opened it. Read it again.');
            $alone === null && $draft->made_by === $me->id && throw new Refusal('You wrote it. Somebody else has to read and approve it.');
            LabMethodVersion::query()->where(['method_id' => $draft->method_id, 'state' => 'current'])->update(['state' => 'old']);
            $draft->update(['state' => 'current', 'approved_by' => $alone === null ? $me->id : null, 'alone' => $alone, 'approved_at' => now(), 'valid_until' => $until]);

            // Whoever approves has read it.
            $this->mark($draft, $me);

            return $draft;
        });
    }

    public function read(string $version, StaffMember $me, string $area = 'lab'): void
    {
        $found = self::version($version, $area);
        $found->state === 'current' || throw new Refusal('There is a newer version. Read that one.');
        $this->mark($found, $me);
    }

    public function stop(string $id, string $area = 'lab'): void
    {
        self::of($area)->findOrFail($id)->update(['active' => false]);
    }

    /** @return Builder<LabMethod> Methods of the laboratory, or policies of the centre. Never both */
    public static function of(string $area): Builder
    {
        return LabMethod::query()->withoutGlobalScope('area')->where('area', $area);
    }

    public static function version(string $id, string $area): LabMethodVersion
    {
        $version = LabMethodVersion::query()->findOrFail($id);
        self::of($area)->findOrFail($version->method_id);

        return $version;
    }

    public function pdf(LabMethodVersion $version): string
    {
        $file = $this->lock->decryptString((string) $this->disk()->get($version->path()));
        hash('sha256', $file) === $version->pdf_print || throw new RuntimeException('The file is not the one that was approved.');

        return $file;
    }

    private function mark(LabMethodVersion $version, StaffMember $me): void
    {
        LabMethodRead::query()->insertOrIgnore(['centre_id' => $version->getAttribute('centre_id'), 'version_id' => $version->id, 'staff_member_id' => $me->id, 'created_at' => now()]);
    }

    private function disk(): Filesystem
    {
        return Storage::disk(config()->string('platform.papers_disk'));
    }
}
