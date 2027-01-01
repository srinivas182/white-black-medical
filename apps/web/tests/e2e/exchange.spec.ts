import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
const today = (add = 0) => { const d = new Date(Date.now() + add * 86_400_000); return new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Johannesburg' }).format(d); };

test('another system reads only after the patient said yes, and stops at once', async ({ page, browser, playwright }) => {
    test.setTimeout(240_000);
    const [owner, patient] = [number(), number()];
    const centre = `Exchange ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--letters=${patient}`, '--exchange']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Integrations');
    await press(page, /^Systems that read here/);
    await expect(page.getByRole('heading', { name: '2 systems can read here' })).toBeVisible();
    await looksRight(page, 'exchange-board');

    // The owner lets one in.
    await press(page, 'Let a system in');
    await press(page, 'Let it in');
    await expect(page.getByText('Type the name of the system.')).toBeVisible();
    await page.getByLabel(/^Name of the system/).fill('City Eye Records');
    await page.getByLabel(/^Who runs it/).fill('City Eye Hospital');
    await page.getByLabel(/^Why do they need it/).fill('So that their doctors see your values before an operation.');
    await page.getByLabel(/^Medicines/).check();
    await page.getByLabel('Agreement signed on').fill(today(-3));
    await page.getByLabel(/^Last day/).fill(today(120));
    await page.getByLabel(/^Whom do you call/).fill('Ann, 010 555 0111');
    await page.getByLabel(/^They keep the data in South Africa/).check();
    await looksRight(page, 'exchange-new');
    await press(page, 'Let it in');
    await expect(done(page)).toContainText('City Eye Records can read here now');
    const key = await page.getByTestId('exchange-key').innerText();
    await looksRight(page, 'exchange-key');
    const text = await page.locator('dd').allInnerTexts();
    const [address, name] = [text.find((x) => x.includes('/api/fhir/r4/'))!, text.find((x) => x.startsWith('bwm-'))!];
    await page.reload();
    await expect(page.getByTestId('exchange-key')).toHaveCount(0);

    // A machine with the key: nobody has said yes, so it gets nobody.
    const machine = await playwright.request.newContext();
    const short = (await (await machine.post(`${address}/token`, { form: { grant_type: 'client_credentials', client_id: name, client_secret: key } })).json()).access_token as string;
    const read = async (path: string) => { const r = await machine.get(`${address}${path}`, { headers: { Authorization: `Bearer ${short}` } }); return { status: r.status(), body: await r.json() }; };
    expect((await read('/Patient')).body.entry).toBeUndefined();

    // The patient finds it under Share, and says yes.
    const zanele = await someone(browser);
    await signIn(zanele, patient);
    await zanele.getByLabel('Birth date').fill('1991-04-17');
    await press(zanele, 'Open');
    await expect(zanele.getByLabel('Birth date')).toHaveCount(0);
    await zanele.goto('/me/share');
    await press(zanele, 'Look and decide');
    const card = zanele.getByRole('region', { name: 'City Eye Records for Zanele' });
    await looksRight(zanele, 'exchange-mine');
    await card.getByRole('button', { name: 'Choose what they may read' }).click();
    await expect(card.getByLabel(/^Medicines/)).not.toBeChecked();
    await looksRight(zanele, 'exchange-choose');
    await card.getByRole('button', { name: 'I say yes' }).click();
    await expect(done(zanele)).toContainText('You said yes');

    const who = (await read('/Patient')).body.entry[0].resource;
    expect(who.name[0].text).toBe('Zanele Dube');
    expect((await read(`/Observation?patient=${who.id}`)).body.total).toBeGreaterThan(5);
    expect((await read(`/MedicationRequest?patient=${who.id}`)).body.total).toBe(0);
    await zanele.reload();
    await expect(card.getByText('Values', { exact: true })).toBeVisible();
    // Asked for and not allowed: nothing went out, so nobody is worried.
    await expect(card.getByRole('list', { name: 'What they have read' }).getByText('Medicines')).toHaveCount(0);
    await looksRight(zanele, 'exchange-read');
    await card.getByRole('button', { name: 'Stop it now' }).click();
    await expect(done(zanele)).toContainText('It is stopped');
    expect((await read(`/Observation?patient=${who.id}`)).status).toBe(404);

    // The owner sees each time, and stops the system.
    await page.reload();
    await expect(page.getByText('The patient has not said yes, or it does not exist')).toBeVisible();
    await looksRight(page, 'exchange-system');
    await press(page, 'Stop it');
    await page.getByLabel(/^Why\?/).fill('Only a test');
    await press(page, 'Stop it now');
    await expect(done(page)).toContainText('It is stopped');
    expect((await read('/Patient')).status).toBe(401);

    await page.goto('/centre/exchange/example');
    await press(page, 'Values');
    await expect(page.getByText('Blood pressure: 124 mmHg and 78 mmHg')).toBeVisible();
    await looksRight(page, 'exchange-example');

    // At the desk, for a patient without a phone.
    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Zanele Dube' }).filter({ visible: true }).first().click();
    await press(page, 'Other systems');
    await looksRight(page, 'exchange-desk');
    await press(page, 'The patient said yes');
    await expect(page.getByText('How did the patient say it?').last()).toBeVisible();
    await press(page, 'Signed on paper');
    await press(page, 'The patient said yes');
    await expect(done(page)).toContainText('The yes is written down');
});

test('HQ sees if the exchange works, and no name', async ({ page }) => {
    test.setTimeout(120_000);
    const phone = number();
    execFileSync('php', ['artisan', 'demo:centre', number(), `Swap ${phone.slice(4)}`, `--letters=${number()}`, '--exchange']);
    execFileSync('php', ['artisan', 'hq:add', phone, 'Lindiwe Test', 'hq-super-admin']);
    await signIn(page, phone);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await menu(page, 'Data exchange');
    await expect(page.getByText(`Swap ${phone.slice(4)}`).filter({ visible: true }).first()).toBeVisible();
    await expect(page.getByText('Demo Hospital Records')).toHaveCount(0);
    await looksRight(page, 'exchange-hq');
});
