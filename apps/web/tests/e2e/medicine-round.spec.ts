import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { codesOf } from './codes';
import { looksRight, done, number, setUpSecondStep, signIn, someone } from './people';

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('two nurses give medicines: a second person, both scans, a refusal, an allergy, and the paper', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, doctor, nurse, pharmacist, second] = [number(), number(), number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--scripts', '--beds=', '--coming=', `--round=${doctor}`, `--nurse=${nurse}`, `--medicines=${pharmacist}`, '--shelf', `--cupboards=${second}`, '--scans', '--giving']);
    const { bands, labels } = codesOf(centre);

    // The second person looks, and only then the first one gives it.
    const other = await someone(browser);
    await come(other, second, centre);
    await other.goto('/centre/beds');
    await other.getByRole('button', { name: 'Medicine round', exact: true }).click();
    await expect(other.getByRole('heading', { name: 'By the hour' })).toBeVisible();
    await looksRight(other, 'giving-board');
    await other.getByRole('button', { name: 'I have looked at it: Maria van Zyl' }).click();
    await expect(done(other)).toContainText('Now it can be given.');

    await come(page, nurse, centre);
    await page.goto('/centre/beds/medicine-round');
    await page.getByRole('button', { name: 'It was given: Maria van Zyl' }).click();
    await expect(done(page)).toContainText('Written down: given');
    await page.getByRole('button', { name: /^Everybody/ }).click();
    await page.getByRole('button', { name: 'Go to this patient: Bongani Dlamini' }).click();
    await expect(page.getByRole('heading', { name: 'First the band' })).toBeVisible();
    await looksRight(page, 'giving-patient');
    const scan = async (code: string) => { const box = page.getByRole('textbox', { name: /^Code of/ }); await box.fill(code); await box.press('Enter'); };
    await scan(bands['Yusuf Ismail']!);
    await expect(page.getByRole('heading', { name: 'This is somebody else' })).toBeVisible();
    await scan(bands['Bongani Dlamini']!);
    await expect(page.getByText('Band scanned')).toBeVisible();
    await scan(labels['Exampril EX210']!);
    await expect(page.getByRole('heading', { name: 'This box fits this line' })).toBeVisible();
    await page.getByRole('button', { name: /^Ward A, trolley/ }).click();
    await page.getByLabel(/^How many do you take out/).fill('1');
    await looksRight(page, 'giving-form');
    await page.getByRole('button', { name: 'It was given' }).click();
    await expect(done(page)).toContainText('Written down: given');
    await expect(page.getByText(/Taken from a cupboard/)).toBeVisible();
    await page.getByRole('button', { name: /^Take back: Exampril/ }).click();
    await page.getByLabel('Why was it wrong?').fill('Wrong tap');
    await page.getByRole('button', { name: 'Take it back' }).click();
    await expect(done(page)).toContainText('Taken back');

    // Without a scan it asks why, and a refusal needs no scan.
    await page.getByRole('button', { name: /^Refused or not given: Exampril/ }).click();
    await page.getByRole('button', { name: 'Nothing by mouth' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down: not given');

    // The same word in the allergies, and "only when needed".
    await page.goto('/centre/beds');
    const yusuf = JSON.parse(/\{.*\}/.exec(execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); echo json_encode(app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => ['id' => App\\Wards\\StayBand::query()->where('code', '${bands['Yusuf Ismail']}')->sole()->stay_id]));`]).toString())![0]).id as string;
    await page.goto(`/centre/stays/${yusuf}/give`);
    await page.getByRole('button', { name: 'Give Samplofen 200 mg' }).click();
    await page.getByRole('button', { name: 'It was given' }).click();
    await expect(page.getByText('The same word stands in the allergies. Write which doctor you asked')).toBeVisible();
    await looksRight(page, 'giving-allergy');
    await page.getByRole('button', { name: 'Paper without network' }).click();
    await expect(page.getByRole('heading', { name: 'Yusuf Ismail' })).toBeVisible();
    await looksRight(page, 'giving-paper');

    // The rule of the hospital.
    const desk = await someone(browser);
    await come(desk, pharmacist, centre);
    await desk.goto('/centre/beds/medicine-round/rule');
    await expect(desk.getByText('Late after 60 minutes')).toBeVisible();
    await desk.getByRole('button', { name: 'New version' }).click();
    await desk.getByLabel(/^Late after/).fill('45');
    await looksRight(desk, 'giving-rule');
    await desk.getByRole('button', { name: 'Save, then a second person signs' }).click();
    await expect(done(desk)).toContainText('It counts when a second person has signed it.');
    await expect(desk.getByText('Somebody else has to read and sign it.')).toBeVisible();
});
