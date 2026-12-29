import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { looksRight, done, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]).toString();

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

/** Codes of the made-up centre: bands by name of the patient, labels by thing. */
export function codesOf(centre: string): { bands: Record<string, string>; labels: Record<string, string> } {
    const text = artisan('tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); echo 'BEGIN'.json_encode(app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => ['bands' => App\\Wards\\StayBand::query()->whereNull('ended_at')->where('known', true)->get()->mapWithKeys(fn ($b) => [App\\Patients\\Patient::query()->withoutGlobalScope('real')->find(App\\Wards\\Stay::query()->find($b->stay_id)->patient_id)->name() => $b->code]), 'labels' => App\\Scans\\ScanLabel::query()->whereNotNull('item_id')->get()->mapWithKeys(fn ($l) => [App\\Shelf\\ShelfItem::query()->find($l->item_id)->name.' '.$l->batch => $l->code])])).'END';`);
    return JSON.parse(text.slice(text.indexOf('BEGIN') + 5, text.lastIndexOf('END')));
}

test('a wrong band and a wrong box stop loudly, a pair of names needs two people, and a scanner is tested', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, doctor, nurse, pharmacist, second] = [number(), number(), number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--scripts', '--beds=', '--coming=', `--round=${doctor}`, `--nurse=${nurse}`, `--medicines=${pharmacist}`, '--shelf', `--cupboards=${second}`, '--scans');
    const { bands, labels } = codesOf(centre);
    const [bongani, yusuf] = [bands['Bongani Dlamini']!, bands['Yusuf Ismail']!];

    await come(page, second, centre);
    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Scan', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'First the band' })).toBeVisible();
    const scan = async (code: string) => { const box = page.getByRole('textbox', { name: /^Code of/ }); await box.fill(code); await box.press('Enter'); };
    await scan(labels['Exampril EX210']!);
    await expect(page.getByRole('heading', { name: 'First the band' }).last()).toBeVisible();
    await scan(bongani);
    await expect(page.getByRole('heading', { name: 'Bongani Dlamini', exact: true })).toBeVisible();
    await scan('01060012345678991728063010EX140');
    await expect(page.getByRole('heading', { name: 'Fits a signed line' })).toBeVisible();
    await expect(page.getByText('This is not a yes.')).toBeVisible();
    await looksRight(page, 'scan-fits');
    await scan(yusuf);
    await expect(page.getByRole('heading', { name: 'This is somebody else' })).toBeVisible();
    await looksRight(page, 'scan-other');
    await scan(labels['Gloves GL12']!);
    await expect(page.getByRole('heading', { name: 'This is not a medicine' })).toBeVisible();
    await page.getByRole('button', { name: 'Next patient' }).click();
    await scan(yusuf);
    await scan(labels['Exampril EX210']!);
    await expect(page.getByRole('heading', { name: 'Stop. It is not on the signed list' })).toBeVisible();
    await looksRight(page, 'scan-stop');

    // The same in a cupboard: band, then what is taken.
    await page.goto('/centre/beds/cupboards');
    await page.getByRole('button', { name: 'Open Ward A, trolley' }).click();
    await page.getByRole('button', { name: 'Take for a patient' }).click();
    await page.getByLabel('Or scan the band').fill(yusuf);
    await page.getByLabel('Or scan the band').press('Enter');
    const take = page.getByRole('textbox', { name: /^Scan what you take/ });
    await take.fill(labels['Wound bandage W310']!);
    await take.press('Enter');
    await expect(page.getByRole('heading', { name: 'This is not a medicine' })).toBeVisible();
    await take.fill(labels['Wound bandage W310']!);
    await take.press('Enter');
    await expect(page.getByRole('button', { name: 'One less: Wound bandage 10 cm, W310' }).locator('xpath=following-sibling::b')).toHaveText('2');
    await looksRight(page, 'scan-take');
    await page.getByRole('button', { name: 'Write down for Yusuf Ismail' }).click();
    await expect(done(page)).toContainText('The cupboard has counted down');
    await page.getByRole('button', { name: 'Print labels for Syringe 5 ml, SY88' }).click();
    await page.getByLabel(/^How many labels/).fill('4');
    await page.getByRole('button', { name: 'Show the labels' }).click();
    await expect(page.getByRole('heading', { name: '4 labels for Syringe 5 ml' })).toBeVisible();
    await looksRight(page, 'scan-labels');

    // The pharmacist: devices, what was stopped, and a pair that somebody else has to sign.
    const desk = await someone(browser);
    await come(desk, pharmacist, centre);
    await desk.goto('/centre/beds/scan/setup');
    await expect(desk.getByRole('heading', { name: '2 of 2 scanners need more test scans' })).toBeVisible();
    await looksRight(desk, 'scan-setup');
    await expect(desk.getByRole('button', { name: 'Sign Demozol syrup 5 mg' })).toBeHidden();
    await desk.getByRole('button', { name: 'Print the test sheet' }).click();
    await expect(desk.getByRole('heading', { name: 'Test sheet' })).toBeVisible();
    await looksRight(desk, 'scan-sheet');
    await desk.goto('/centre/beds/scan/setup');
    await desk.getByRole('button', { name: 'Test Scanner of Ward A' }).click();
    const sheet: Record<string, string> = JSON.parse(/\{.*\}/.exec(artisan('tinker', '--execute', 'echo json_encode(array_map(fn ($c) => $c["code"], App\\Scans\\TestSheet::codes()));'))![0]);
    const field = desk.getByLabel(/^What the scanner reads/);
    for (let i = 0; i < 2; i++) {
        const want = /\d+/.exec(await desk.getByRole('heading', { name: /^Scan number/ }).innerText())![0];
        // The invisible sign inside a square, as a scanner sends it.
        for (const part of sheet[want]!.split('\u001d')) { if (part !== sheet[want]!.split('\u001d')[0]) await field.press('Control+]'); await field.pressSequentially(part); }
        await field.press('Enter');
        await expect(desk.getByText(`Number ${want} is right.`)).toBeVisible();
    }
    await expect(desk.getByText('It has passed: 200 right in a row.')).toBeVisible();
    await looksRight(desk, 'scan-test');
    const read = await someone(browser);
    await come(read, doctor, centre);
    await read.goto('/centre/beds/scan/setup');
    await read.getByRole('button', { name: 'Sign Demozol syrup 5 mg' }).click();
    await expect(done(read)).toContainText('Signed');
});
