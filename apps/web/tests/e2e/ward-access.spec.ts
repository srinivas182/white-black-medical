import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('a nurse finds a closed door, opens it with a reason, and the owner looks at it', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, nurse] = [number(), number()];
    const centre = `Hillside ${nurse.slice(5)}`;
    artisan('demo:centre', owner, centre, '--beds=', '--coming=', `--access=${nurse}`);
    await come(page, nurse, centre);
    await page.goto('/centre/beds?names=1');
    await expect(page.getByRole('heading', { name: 'Ward B' })).toBeVisible();
    const id = execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); echo app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => App\\Wards\\BedTime::query()->whereNull('until_at')->whereIn('bed_id', App\\Wards\\Bed::query()->whereIn('ward_id', App\\Wards\\Ward::query()->where('name', 'Ward B')->select('id'))->select('id'))->value('stay_id'));`]).toString().trim();
    await page.goto(`/centre/stays/${id}`);
    await expect(page.getByRole('heading', { name: 'This patient is on Ward B' })).toBeVisible();
    await looksRight(page, 'door');
    await page.getByRole('button', { name: 'Open it now' }).click();
    await expect(page.getByText('Write in a few words why you need it now.')).toBeVisible();
    await page.getByLabel(/^Why do you need it/).fill('The bell rings and nobody is there');
    await page.getByRole('button', { name: 'Open it now' }).click();
    await expect(done(page)).toContainText('It is open');
    await expect(page).toHaveURL(new RegExp(`/centre/stays/${id}`));

    const other = await browser.newContext(test.info().project.use);
    const desk = await other.newPage();
    await come(desk, owner, centre);
    await desk.goto('/centre/beds');
    await desk.getByRole('button', { name: 'Who opens what' }).click();
    await expect(desk.getByRole('heading', { name: 'Look at 3 openings' })).toBeVisible();
    await expect(desk.getByText('The bell rings and nobody is there')).toBeVisible();
    await looksRight(desk, 'access');
    await desk.getByRole('button', { name: /^It was right: Lerato Nkosi/ }).first().click();
    await expect(done(desk)).toContainText('It was right');
    await desk.getByRole('button', { name: /^It was not right: Lerato Nkosi/ }).first().click();
    await desk.getByLabel('What do you do about it?').fill('We talk about it tomorrow');
    await desk.getByRole('button', { name: 'It was not right', exact: true }).click();
    await expect(desk.getByRole('heading', { name: 'Look at 1 opening' })).toBeVisible();

    // Whoever has no shift and no chosen role is named before the rule counts.
    await desk.getByRole('button', { name: 'Change the rule' }).click();
    await desk.getByRole('checkbox', { name: /^Ward doctor/ }).click();
    await expect(desk.getByRole('main').getByText(/Dr Themba Zulu/)).toBeVisible();
    await looksRight(desk, 'access-rule');
    await desk.getByLabel(/^Who decided this/).fill('Clinical lead and lawyer');
    await desk.getByRole('button', { name: 'Turn it on' }).click();
    await expect(done(desk)).toContainText('It counts from now on');
    await other.close();
});

test('the hospital writes the size of its bands, and scans the test band', async ({ page }) => {
    test.setTimeout(150_000);
    const desk = number();
    const centre = `Hillside ${desk.slice(5)}`;
    artisan('demo:centre', number(), centre, `--beds=${desk}`, '--coming=');
    await come(page, desk, centre);
    await page.goto('/centre/beds/setup');
    await page.getByRole('button', { name: 'Size of the bands' }).click();
    await page.getByRole('button', { name: /^Printer for bands/ }).click();
    await page.getByLabel(/^Length/).fill('279');
    await page.getByRole('button', { name: /^Square/ }).click();
    await page.getByRole('button', { name: 'Save the size' }).click();
    await expect(done(page)).toContainText('The size is saved');
    await looksRight(page, 'band-setup');
    // Nobody can print before the size has come. On GitHub it came late once, and the strip was as wide as the page.
    await page.route('**/bands/size.css', async (r) => { await new Promise((go) => { setTimeout(go, 1500); }); await r.continue(); });
    await page.getByRole('button', { name: 'Open the test band' }).click();
    await expect(page.getByRole('heading', { name: 'Test band', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'The size comes' })).toBeDisabled();
    await expect(page.getByRole('button', { name: 'Print', exact: true })).toBeEnabled();
    await looksRight(page, 'band-test');

    // On paper: exactly this size, one page, nothing cut off.
    const size = page.viewportSize()!;
    await page.setViewportSize({ width: 1200, height: 400 });
    await page.emulateMedia({ media: 'print' });
    const band = page.getByRole('region', { name: 'Band' });
    const box = (await band.boundingBox())!;
    expect(Math.abs(box.width - (279 / 25.4) * 96)).toBeLessThan(1.5);
    expect(Math.abs(box.height - (25 / 25.4) * 96)).toBeLessThan(1.5);
    expect(await band.evaluate((e) => e.scrollHeight <= e.clientHeight + 1 && e.scrollWidth <= e.clientWidth + 1)).toBe(true);
    const [words, code] = [(await band.locator('.band-name').boundingBox())!, (await band.locator('.band-square').boundingBox())!];
    expect(code.x - words.x).toBeLessThan((80 / 25.4) * 96);
    const pdf = (await page.pdf({ preferCSSPageSize: true })).toString('latin1');
    expect(pdf.match(/\/Type\s*\/Page\b/g)).toHaveLength(1);
    const media = /\/MediaBox\s*\[\s*0 0 ([\d.]+) ([\d.]+)/.exec(pdf)!;
    expect([Math.round(Number(media[1])), Math.round(Number(media[2]))]).toEqual([791, 71]);
    if (process.env.SHOTS) await band.screenshot({ path: `${process.env.SHOTS}/band-true-${test.info().project.name}.png` });
    await page.emulateMedia({ media: null });
    await page.setViewportSize(size);
    await page.getByRole('button', { name: 'Back', exact: true }).click();
    await page.getByLabel(/^Now scan the test band/).fill('1234567890');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('alert').first()).toContainText('This is not the code of the test band');
    await page.getByLabel(/^Now scan the test band/).fill('0123456789');
    await page.keyboard.press('Enter');
    await expect(done(page)).toContainText('The scanner reads it');
});
