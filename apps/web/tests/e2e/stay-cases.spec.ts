import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('a case manager asks for more days, writes down a no, and tells the patient what it costs', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [desk, patient] = [number(), number()];
    const centre = `Hillside ${desk.slice(5)}`;
    artisan('demo:centre', number(), centre, `--beds=${desk}`, '--coming=', `--cases=${patient}`);
    artisan('tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => App\\Centres\\StaffMember::query()->get()->first(fn ($m) => $m->name === 'Zodwa Mthembu')->update(['roles' => ['case-manager']]));`);
    await come(page, desk, centre);
    await page.goto('/centre/beds/cases');
    await expect(page.getByText('Nobody goes home because of an answer', { exact: false })).toBeVisible();
    await looksRight(page, 'case-board');
    await page.getByRole('button', { name: 'Open the case of Bongani Dlamini' }).click();
    await expect(page.getByRole('heading', { name: 'Bongani Dlamini' })).toBeVisible();
    await looksRight(page, 'case-file');

    await page.getByRole('button', { name: 'I have asked for more days' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Choose how you asked.')).toBeVisible();
    await page.getByRole('button', { name: 'Phone', exact: true }).click();
    const day = (n: number) => new Date(Date.now() + n * 86_400_000).toISOString().slice(0, 10);
    await page.getByLabel('Until which day?').fill(day(4));
    await page.getByLabel(/^Why are more days needed\?/).fill('Dr Zulu: the wound needs care');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toBeVisible();
    await page.getByRole('button', { name: 'Write down the answer' }).click();
    await page.getByRole('button', { name: 'No', exact: true }).click();
    await expect(page.getByText('The patient stays as long as the doctors say.')).toBeVisible();
    await page.getByLabel(/^Number of the answer/).fill('N-1');
    await page.getByRole('button', { name: 'Write down the answer' }).click();
    await expect(page.getByText('Write what happens now', { exact: false })).toBeVisible();
    await page.getByLabel(/^What happens now\?/).fill('Dr Zulu calls their doctor');
    await looksRight(page, 'case-no');
    await page.getByRole('button', { name: 'Write down the answer' }).click();
    await expect(done(page)).toBeVisible();
    await expect(page.getByText('Dr Zulu calls their doctor')).toBeVisible();

    await page.getByRole('button', { name: 'Summary for the medical aid' }).click();
    await page.getByRole('button', { name: 'Make the paper' }).click();
    await expect(page.getByText('Tick at least one line', { exact: false })).toBeVisible();
    await page.getByRole('checkbox', { name: /^Patient/ }).click();
    await page.getByRole('checkbox', { name: /^Here since/ }).click();
    await page.getByRole('checkbox', { name: /^The patient knows it/ }).click();
    await looksRight(page, 'case-summary');
    await page.getByRole('button', { name: 'Make the paper' }).click();
    await expect(page.getByRole('heading', { name: 'Summary of a stay' })).toBeVisible();
    await looksRight(page, 'case-paper');
    await page.getByRole('button', { name: 'Back', exact: true }).click();

    await page.getByRole('button', { name: 'Count the costs' }).click();
    await page.getByLabel(/^Goes home most likely on/).fill(day(2));
    await page.getByLabel('Patient pays at most').fill('2000');
    await looksRight(page, 'case-count');
    await page.getByRole('button', { name: 'Show it to the patient' }).click();
    await expect(done(page)).toContainText('The patient can see it now');
    await page.getByRole('button', { name: 'Paper for the patient' }).click();
    await expect(page.getByRole('heading', { name: 'What your stay costs' })).toBeVisible();
    await looksRight(page, 'case-costs');

    const home = await someone(browser);
    await signIn(home, patient);
    await home.getByLabel('Your birth date').fill('1949-02-14');
    await home.getByRole('button', { name: 'Open' }).click();
    await home.getByRole('region', { name: 'Costs of the stay' }).getByRole('button', { name: 'Read the costs' }).click();
    await expect(home.getByRole('heading', { name: 'Bongani is in hospital' })).toBeVisible();
    await expect(home.getByText('An estimate, not a bill and not a promise')).toBeVisible();
    await looksRight(home, 'my-stay-costs');
});
