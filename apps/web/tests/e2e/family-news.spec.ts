import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
const inside = (centre: string, code: string) => execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); echo app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => ${code});`]).toString().trim();

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('the ward writes down a yes, sends a word, and the daughter reads it behind a code', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--beds=', '--coming=', '--news=');
    await come(page, owner, centre);
    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Family news' }).click();
    await expect(page.getByRole('heading', { name: 'When people may visit' })).toBeVisible();
    await looksRight(page, 'family-board');
    await page.getByRole('button', { name: 'No yes', exact: true }).click();
    await page.getByRole('button', { name: /^Open the family of/ }).first().click();
    await expect(page.getByText('There is no yes. Tell nobody anything', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: 'Add somebody' }).click();
    await page.getByLabel('Name', { exact: true }).fill('Lindi Test');
    await page.getByLabel('Phone', { exact: true }).fill(number());
    await page.getByLabel(/^Who is it/).fill('daughter');
    await page.getByRole('checkbox', { name: 'That the patient is here, and when to visit' }).click();
    await page.getByRole('checkbox', { name: 'A short word from the ward' }).click();
    await page.getByRole('button', { name: 'Write down the yes' }).click();
    await expect(page.getByText('Choose who said yes.')).toBeVisible();
    await page.getByRole('button', { name: 'The patient, on a signed paper' }).click();
    await page.getByLabel(/^Where does the signed paper lie/).fill('Folder of Ward A');
    await page.getByRole('button', { name: 'Write down the yes' }).click();
    await expect(done(page)).toContainText('Written down');

    await page.getByRole('button', { name: 'Send news' }).click();
    await page.getByRole('button', { name: 'May go home soon' }).click();
    await expect(page.getByText('Nobody may know this.')).toBeVisible();
    await page.getByRole('button', { name: 'A word from the ward' }).click();
    await page.getByLabel(/^Your words/).fill('She slept well and had breakfast');
    await expect(page.getByTestId('news-shown')).toHaveText('She slept well and had breakfast');
    await page.getByRole('button', { name: 'Send it now' }).click();
    await expect(page.getByText('Read it once more, then tick the box.')).toBeVisible();
    await page.getByRole('checkbox', { name: /^I have read it once more/ }).click();
    await looksRight(page, 'family-tell');
    await page.getByRole('button', { name: 'Send it now' }).click();
    await expect(done(page)).toContainText('One message is on its way');
    await page.getByText('Show the code').click();
    await looksRight(page, 'family-stay');
    const code = (await page.locator('details .num').first().innerText()).replace(/\D/g, '');
    const token = inside(centre, `App\\Wards\\Relative::query()->get()->firstWhere('name', 'Lindi Test')->token`);

    const home = await someone(browser);
    await home.goto(`/family/${token}`);
    await expect(home).toHaveURL(/\/family$/);
    await expect(home.getByText(centre)).toHaveCount(0);
    await looksRight(home, 'family-door');
    await home.getByLabel('Your code').fill(code === '000000' ? '111111' : '000000');
    await home.getByRole('button', { name: 'Read the news' }).click();
    await expect(home.getByRole('alert').first()).toContainText('The code does not fit');
    await home.getByLabel('Your code').fill(code);
    await home.getByRole('button', { name: 'Read the news' }).click();
    await expect(home.getByRole('heading', { name: 'She slept well and had breakfast' })).toBeVisible();
    await expect(home.getByRole('heading', { name: 'When you may visit' })).toBeVisible();
    await looksRight(home, 'family-page');
    await page.getByRole('button', { name: 'No more news for Lindi Test' }).click();
    await expect(done(page)).toContainText('No more news');
    await home.reload();
    await expect(home.getByRole('heading', { name: 'There is news for you' })).toBeVisible();

    // Paper to sign: nothing is ticked, and it fits on paper.
    await page.getByRole('button', { name: 'Paper to sign' }).click();
    await expect(page.getByRole('heading', { name: 'Who may be told while I am here?' })).toBeVisible();
    await looksRight(page, 'family-paper');

    await page.goto('/centre/beds/family');
    await page.getByRole('button', { name: 'Change the times: all other wards' }).click();
    await page.getByRole('button', { name: 'More hours' }).click();
    await page.getByRole('group', { name: 'Days, line 3' }).getByRole('button', { name: 'Sun' }).click();
    await page.getByRole('button', { name: 'Save the times' }).click();
    await expect(page.getByText('Write a time, like 15:00.')).toBeVisible();
    await page.locator('#from-2').fill('10:00');
    await page.locator('#until-2').fill('11:30');
    await page.getByRole('button', { name: 'Save the times' }).click();
    await expect(done(page)).toContainText('Saved');
    await expect(page.getByText('10:00–11:30').first()).toBeVisible();
});

test('a patient decides who may be told, and takes it back', async ({ page }) => {
    test.setTimeout(150_000);
    const [owner, patient] = [number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--beds=', `--coming=${patient}`, '--news=');
    await signIn(page, patient);
    await page.getByLabel('Your birth date').fill('1983-02-25');
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(page.getByRole('heading', { level: 1 })).not.toHaveText('Is it really you?');
    await page.goto('/me/stay');
    await page.getByRole('button', { name: 'Who may be told' }).click();
    await expect(page.getByRole('heading', { name: 'Nobody is told anything' })).toBeVisible();
    await page.getByRole('button', { name: 'Somebody may know' }).click();
    await page.getByLabel('Name of this person').fill('Lerato Test');
    await page.getByLabel('Phone of this person').fill(number());
    await page.getByRole('button', { name: 'Yes, this person may know' }).click();
    await expect(page.getByText('Choose at least one thing that this person may know.')).toBeVisible();
    await page.getByRole('checkbox', { name: 'When I go home' }).click();
    await page.getByRole('button', { name: 'Yes, this person may know' }).click();
    await expect(done(page)).toContainText('Written down');
    await expect(page.getByText('Tell Lerato Test this code, best by voice:')).toBeVisible();
    await looksRight(page, 'family-mine');
    await page.getByRole('button', { name: 'No more news for Lerato Test' }).click();
    await expect(done(page)).toContainText('No more news');
    await expect(page.getByText('Tell Lerato Test this code, best by voice:')).toHaveCount(0);
});
