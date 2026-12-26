import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { usable } from './checks';
import { number, paper } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
const php = (code: string) => execFileSync('php', ['artisan', 'tinker', '--execute', code]).toString().trim();
const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: typeof name === 'string' }).click();

/** Fits on the phone, can be tapped, can be read. */
async function shot(page: Page, name: string) {
    await usable(page);
    const bad = await page.evaluate(() => ({
        wide: [...document.querySelectorAll('*')].filter((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && (r.right > window.innerWidth + 1 || r.left < -1); }).length,
        small: [...document.querySelectorAll('[role=button],[role=tab],input')].map((e) => ({ h: e.getBoundingClientRect().height, n: e.getAttribute('aria-label') })).filter(({ h }) => h > 0 && h < 43.5),
    }));
    expect(bad).toEqual({ wide: 0, small: [] });
    if (!process.env.SHOTS) return;
    const size = page.viewportSize()!;
    const tall = await page.evaluate(() => { const box = [...document.querySelectorAll('*')].sort((a, b) => b.scrollHeight - b.clientHeight - (a.scrollHeight - a.clientHeight))[0]!; return window.innerHeight + box.scrollHeight - box.clientHeight; });
    await page.setViewportSize({ width: size.width, height: tall });
    await page.waitForTimeout(300);
    await page.screenshot({ path: `${process.env.SHOTS}/app-delivery-${name}.png` });
    await page.setViewportSize(size);
}

async function signIn(page: Page, phone: string) {
    await page.goto('http://localhost:8093');
    await page.getByLabel('Phone number').fill(phone);
    await press(page, 'Send me a code');
    const code = await page.getByTestId('code').innerText();
    await page.getByLabel('Code', { exact: true }).fill(code);
    await press(page, 'Sign in');
}
/** The code that only the centre sees. */
const codeOf = (what: 'Delivery' | 'SetupJob', crew: string, where: string) => php(`$c = App\\Delivery\\CrewMember::query()->where('account_id', App\\Identity\\Account::forPhone(App\\Identity\\Phone::from('${crew}'))->id)->sole(); echo App\\Delivery\\${what}::query()->where('branch_id', $c->branch_id)->whereNotNull('code')${where}->firstOrFail()->code;`);

test('delivery app: pick with a scan, load, hand over with and without internet, set up a machine', async ({ page, context }) => {
    test.setTimeout(240_000);
    const [owner, seller, manager, crew] = [number(), number(), number(), number()];
    artisan('demo:centre', owner, 'Sunrise Clinic');
    artisan('demo:shop', seller, 'Ubuntu Medical', `--branches=${manager}`, `--crew=${crew}`, `--centre=${owner}`);
    await signIn(page, crew);
    await expect(page.getByText('Hello Thandi')).toBeVisible();
    await shot(page, 'home');

    // The warehouse
    await page.getByRole('tab', { name: 'Pick' }).click();
    await expect(page.getByText('2 orders to pack')).toBeVisible();
    await shot(page, 'picks');
    await page.getByRole('button', { name: /2 products/ }).click();
    await page.getByLabel('Batch on the box of Nitrile gloves, powder free').first().fill('GL-2301');
    await press(page, 'Batch GL-2207 goes in');
    await expect(page.getByText(/Take GL-2207: it ends first/)).toBeVisible();
    await shot(page, 'pick');
    for (let i = 0; i < 6 && !(await page.getByText('All of it is here').isVisible()); i++) {
        const left = await page.getByText(/^\d+ of \d+ still to find$/).innerText();
        const batch = (await page.getByText(/^Batch \S+$/).first().innerText()).replace('Batch ', '');
        await page.getByLabel(/^Batch on the box of/).first().fill(batch);
        await press(page, `Batch ${batch} goes in`);
        await expect(page.getByText(left, { exact: true })).toHaveCount(0);
    }
    await page.getByLabel('How many boxes?').fill('2');
    await press(page, 'It is packed');
    const label = await page.getByText(/^BW\d+$/).innerText();
    await shot(page, 'packed');

    // The driver
    await page.getByRole('tab', { name: 'Route' }).click();
    await expect(page.getByText('2 stops to go')).toBeVisible();
    await shot(page, 'route');
    await page.getByLabel('Number on the box').fill('BW1');
    await press(page, 'Put it into the van');
    await expect(page.getByText(/We do not know this number/)).toBeVisible();
    await page.getByLabel('Number on the box').fill(label);
    await press(page, 'Put it into the van');
    await expect(page.getByText('It is in the van', { exact: true })).toBeVisible();
    await press(page, 'Leave with these too');
    await expect(page.getByText('3 stops to go')).toBeVisible();

    // The first one pays at the door. It is not always the first of the list, so by what stands on it.
    await press(page, 'I am at the next stop');
    await expect(page.getByText('What you hand over')).toBeVisible();
    await press(page, 'It is handed over');
    await expect(page.getByText('Who took it?')).toBeVisible();
    await page.getByLabel('Name').fill('Sister Dlamini');
    await page.getByLabel('Code of the centre').fill('000000');
    await press(page, 'It is handed over');
    await expect(page.getByText('This is not the code.', { exact: false })).toBeVisible();
    await shot(page, 'stop');
    await page.getByLabel('Code of the centre').fill(codeOf('Delivery', crew, "->where('place', 1)"));
    await press(page, 'Not all good: Digital thermometer, fast');
    await page.getByLabel('How many of the 2 are good?').fill('1');
    await press(page, 'Broken');
    await press(page, 'It is handed over');
    await expect(page.getByText('2 stops to go')).toBeVisible();

    // No internet at the door: it waits on the phone, and is sent once when the line is back.
    await press(page, 'I am at the next stop');
    await context.route('**/api/v1/crew/**', (r) => r.abort());
    await page.getByLabel('Name').fill('Sister Dlamini');
    await page.getByLabel('Code of the centre').fill(codeOf('Delivery', crew, "->where('place', 2)"));
    await press(page, 'It is handed over');
    await expect(page.getByText('Did they pay?', { exact: true })).toBeVisible();
    await press(page, 'In cash');
    await press(page, 'It is handed over');
    await expect(page.getByText('Waits for internet').first()).toBeVisible();
    await expect(page.getByText('1 stop to go')).toBeVisible();
    await shot(page, 'offline');
    await page.getByRole('button', { name: 'Sign out' }).click();
    await expect(page.getByText('1 step waits for internet')).toBeVisible();
    await shot(page, 'waiting');
    await context.unroute('**/api/v1/crew/**');
    await press(page, 'Send them now');
    await expect(page.getByText('1 step waits for internet')).toHaveCount(0);

    // Nobody is there.
    await page.getByRole('tab', { name: 'Route' }).click();
    await expect(page.getByText('R645 cash with you')).toBeVisible();
    await press(page, 'I am at the next stop');
    await press(page, 'I could not hand it over');
    await press(page, 'Nobody was there');
    await shot(page, 'back');
    await press(page, 'I bring it back');
    await expect(page.getByText('Done today')).toBeVisible();
    await shot(page, 'done');

    // The machine
    await page.getByRole('tab', { name: 'Machines' }).click();
    await page.getByRole('button', { name: /^Set up: Steriliser 18 litres/ }).click();
    const sent = (await page.getByText(/^We sent number/).innerText()).replace('We sent number ', '');
    await page.getByLabel('Serial number on the machine').fill(sent);
    await press(page, 'It is safe and works');
    await expect(page.getByText('Answer each check')).toBeVisible();
    for (const [i] of [...Array(7)].entries()) await page.getByRole('button', { name: 'Yes', exact: true }).nth(i).click();
    await page.getByLabel('The machine shows, the tested device shows').fill('134 and 134,2 °C');
    await page.getByLabel('Who did you show it to?').fill('Sister Dlamini');
    await page.getByLabel('Code of the centre').fill(codeOf('SetupJob', crew, ''));
    const choosing = page.waitForEvent('filechooser');
    await press(page, 'Photo of the machine, if you want');
    await (await choosing).setFiles(paper(test.info().outputPath('machine.jpg')));
    await expect(page.getByLabel('Your photo')).toBeVisible();
    await shot(page, 'machine');
    await press(page, 'It is safe and works');
    await expect(page.getByText('No machine waits')).toBeVisible();
    await page.getByRole('tab', { name: 'Me' }).click();
    await shot(page, 'me');
    await page.getByRole('button', { name: 'Help', exact: true }).last().click();
    await expect(page.getByText('There is no internet')).toBeVisible();
    await shot(page, 'help');
    await page.getByRole('button', { name: 'Sign out' }).click();
    await expect(page.getByText('For warehouse, drivers and technicians')).toBeVisible();
});

test('delivery app: closed for somebody without work there', async ({ page }) => {
    await signIn(page, number());
    await expect(page.getByText('No work here yet')).toBeVisible();
    await shot(page, 'nobody');
});

/** A photo from the phone. The browser asks for a file instead. */
async function photo(page: Page, label: string) {
    const choosing = page.waitForEvent('filechooser');
    await press(page, label);
    await (await choosing).setFiles('resources/demo/shop/autoclave.jpg');
    await expect(page.getByLabel('Your photo')).toBeVisible();
}

const pick = (page: Page, name: string) => page.getByRole('radio', { name, exact: true }).or(page.getByRole('button', { name, exact: true })).click();

test('delivery app: bring a loan machine, take the broken one to the workshop', async ({ page }) => {
    test.setTimeout(240_000);
    const [owner, seller, manager, crew] = [number(), number(), number(), number()];
    artisan('demo:centre', owner, 'Loan Clinic');
    artisan('demo:shop', seller, 'Loan Supplies', `--branches=${manager}`, `--crew=${crew}`, `--centre=${owner}`, '--after');
    const code = (what: 'Loan' | 'ServiceJob', key: string) => php(`$c = App\\Delivery\\CrewMember::query()->where('account_id', App\\Identity\\Account::forPhone(App\\Identity\\Phone::from('${crew}'))->id)->sole(); echo App\\Service\\${what}::query()->where('${key}', $c->id)->whereNotNull('code')->sole()->code;`);
    await signIn(page, crew);
    await page.getByRole('tab', { name: 'Fetch' }).click();
    await expect(page.getByText('1 way to go')).toBeVisible();
    await shot(page, 'errands');
    await page.getByRole('button', { name: /^Bring a loan machine: Steriliser 12 litres/ }).click();
    await page.getByLabel('Serial number on the machine').fill('LN-999');
    await press(page, 'It stays here');
    await expect(page.getByText('It has to be LN-201.', { exact: false })).toBeVisible();
    await page.getByLabel('Serial number on the machine').fill('ln 201');
    await pick(page, 'Clean and whole');
    await press(page, 'It stays here');
    await expect(page.getByText('Take a photo first')).toBeVisible();
    await photo(page, 'Take a photo');
    await page.getByLabel('Name of the person').fill('Nomsa Dlamini');
    await page.getByLabel('Code of the centre').fill(code('Loan', 'crew_id'));
    await shot(page, 'errand');
    await press(page, 'It stays here');
    await expect(page.getByText('Nothing to fetch')).toBeVisible();

    await page.getByRole('tab', { name: 'Machines' }).click();
    await page.getByRole('button', { name: /^Repair: Steriliser 23 litres/ }).click();
    await page.getByLabel('Serial number on the machine').fill('VS-5530');
    await pick(page, 'It goes to the workshop');
    await page.getByLabel('What did you find?').fill('The board is dead');
    await pick(page, 'Yes, it is clean');
    await photo(page, 'Take a photo of the machine');
    await page.getByLabel('Who gave it to you?').fill('Nomsa Dlamini');
    await page.getByLabel('Code of the centre').fill(code('ServiceJob', 'technician_id'));
    await shot(page, 'workshop');
    await press(page, 'I take it with me');
    await expect(page.getByRole('button', { name: /^Repair: Steriliser 23 litres/ })).toHaveCount(0);
    // The button also goes while the phone is still sending.
    await expect.poll(() => php(`echo App\\Service\\ServiceJob::query()->where('stage', 'away')->where('centre_name', 'Loan Clinic')->latest('number')->first()?->proof;`), { timeout: 15_000 }).toBe('code');
});
