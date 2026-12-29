import { execFileSync } from 'node:child_process';

/** Codes of the made-up centre: bands by name of the patient, labels by thing. */
export function codesOf(centre: string): { bands: Record<string, string>; labels: Record<string, string> } {
    const text = execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); echo 'BEGIN'.json_encode(app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => ['bands' => App\\Wards\\StayBand::query()->whereNull('ended_at')->where('known', true)->get()->mapWithKeys(fn ($b) => [App\\Patients\\Patient::query()->withoutGlobalScope('real')->find(App\\Wards\\Stay::query()->find($b->stay_id)->patient_id)->name() => $b->code]), 'labels' => App\\Scans\\ScanLabel::query()->whereNotNull('item_id')->get()->mapWithKeys(fn ($l) => [App\\Shelf\\ShelfItem::query()->find($l->item_id)->name.' '.$l->batch => $l->code])])).'END';`]).toString();
    return JSON.parse(text.slice(text.indexOf('BEGIN') + 5, text.lastIndexOf('END')));
}
