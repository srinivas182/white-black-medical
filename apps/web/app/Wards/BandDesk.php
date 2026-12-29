<?php

declare(strict_types=1);

namespace App\Wards;

use App\Activity\ActivityLog;
use App\Centres\Centre;
use App\Centres\StaffMember;
use App\Look\Looks;
use App\Refusal;
use App\Scripts\ScriptCode;
use App\Tenancy\CentreContext;

/** The size of a band, and a test band. We drive no printer: the page has exactly the size that the hospital wrote, and its computer prints it. */
final readonly class BandDesk
{
    /** Nobody has it: real codes never begin with 0. */
    public const string TEST = '0123456789';

    /** Millimetres that a scanner needs for the code, and people for the numbers under it. */
    private const int LEAST_INSIDE = 12;

    public function __construct(private Looks $looks, private ActivityLog $log, private CentreContext $context) {}

    public function settings(): BandSettings
    {
        return BandSettings::query()->find($this->context->requireCentreId()) ?? new BandSettings;
    }

    /** @param  array{kind: string, width: int, length: int, margin: int, code: string, turned: bool, printer: ?string}  $said */
    public function save(array $said, StaffMember $me): void
    {
        $said['width'] - 2 * $said['margin'] >= self::LEAST_INSIDE || throw new Refusal('The band is too narrow with this margin. Between the margins there have to be '.self::LEAST_INSIDE.' millimetres for the code.');
        // Another size is another band: somebody has to scan it again.
        $this->settings()->fill([...$said, 'made_by' => $me->id, 'tested_at' => null, 'tested_by' => null])->save();
        $this->log->centre($me, 'band.size', ['what' => "{$said['width']} × {$said['length']} mm"]);
    }

    /** Somebody printed the test band and scanned it. */
    public function tested(string $code, StaffMember $me): bool
    {
        if (preg_replace('/\D/', '', $code) !== self::TEST) {
            return false;
        }

        $settings = $this->settings();
        $settings->exists || throw new Refusal('Save the size first.');
        $settings->update(['tested_at' => now(), 'tested_by' => $me->id]);
        $this->log->centre($me, 'band.tested', ['what' => "{$settings->width} × {$settings->length} mm"]);

        return true;
    }

    /** @return array{kind: string, width: int, length: int, margin: int, code: string, turned: bool} */
    public function size(): array
    {
        return $this->settings()->only(['kind', 'width', 'length', 'margin', 'code', 'turned']);
    }

    /** @return array<string, mixed> With a name that nobody has */
    public function example(Centre $centre): array
    {
        return ['id' => '', 'centre' => $this->looks->of($centre)->name(), 'known' => true, 'name' => 'TEST, not a patient', 'born' => '2000-01-01', 'file' => 0, 'code' => self::TEST, 'picture' => ScriptCode::draw(self::TEST), 'size' => $this->size()];
    }

    /** Paper and band in millimetres. The page may not carry it itself, so it is a file of its own. */
    public function paper(): string
    {
        $s = $this->size();
        [$w, $h] = $s['turned'] ? [$s['width'], $s['length']] : [$s['length'], $s['width']];

        $inside = $s['width'] - 2 * $s['margin'];
        $ends = max(4, $s['margin']);
        // Name and code stand together in the middle: around a wrist nobody sees both ends, and the ends are glued.
        // Bars need length, a square needs height. Letters follow the width, so two lines of a long name still fit.
        $code = $s['code'] === 'square' ? $inside : (int) round(min(80, ($s['length'] - 2 * $ends) * 0.45));
        $mm = fn (float $share): string => round($inside * $share, 2).'mm';

        return ($s['kind'] === 'roll' ? "@page { size: {$w}mm {$h}mm; margin: 0; }" : '@page { size: landscape; margin: 10mm; }')."
@media print {
#band { box-sizing: border-box; width: {$s['length']}mm; height: {$s['width']}mm; padding: {$s['margin']}mm {$ends}mm; grid-template-columns: fit-content(100mm) {$code}mm; justify-content: center; gap: 0 4mm; overflow: hidden; border: ".($s['kind'] === 'roll' ? '0' : '1px dashed #000')."; }
#band .band-name { font-size: {$mm(0.25)}; line-height: 1.1; }
#band .band-born { font-size: {$mm(0.17)}; line-height: 1.2; }
#band .band-small { font-size: {$mm(0.13)}; line-height: 1.2; }
#band .band-bars { height: {$mm(0.62)}; }
#band .band-square { width: {$mm(0.84)}; height: {$mm(0.84)}; }
".($s['turned'] ? "#band { position: absolute; top: 0; left: {$s['width']}mm; transform: rotate(90deg); transform-origin: top left; }\n" : '')."}\n";
    }
}
