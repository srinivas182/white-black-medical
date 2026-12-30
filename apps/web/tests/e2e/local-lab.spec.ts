import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const csv = (name: string, unit: string) => ({ name: 'results.csv', mimeType: 'text/csv', buffer: Buffer.from(`Barcode,Test,Result,Unit\nDEMO777777,${name},13.2,${unit}\nQQ123456,${name},12.8,${unit}\n`) });

test.beforeAll(() => { execFileSync('php', ['artisan', 'demo:countries']); });

test('names of tests are joined, and results of another laboratory come in as a file', async ({ page }) => {
    test.setTimeout(240_000);
    const [owner, taker] = [number(), number()];
    const centre = `Karoo ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--tests=${taker}`, '--outside=', '--local-lab'], { timeout: 120_000 });
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await page.goto('/centre/tests');
    await page.getByRole('button', { name: 'Open names and other laboratories' }).click();
    await expect(page.getByRole('heading', { name: 'Which tests are the same?' })).toBeVisible();
    await looksRight(page, 'lab-names');

    await page.getByRole('button', { name: 'Say what Full blood count of Vaal Laboratory is' }).click();
    await page.getByRole('button', { name: 'It is this test' }).click();
    await expect(page.getByText('Compare it with the handbook first', { exact: false })).toBeVisible();
    await page.getByLabel(/^I have compared it with the handbook/).check();
    await page.getByRole('button', { name: 'It is this test' }).click();
    await expect(done(page)).toContainText('You find it under each of these names');

    await page.getByRole('combobox', { name: 'Laboratory', exact: true }).selectOption({ label: 'Karoo Laboratory' });
    await page.getByLabel(/^File with results/).setInputFiles(csv('HB PANEL', 'DM'));
    await page.getByLabel('Number of the report').fill('KL-2001');
    await page.getByLabel('Who signed it there').fill('Dr Made-up Person');
    await page.getByRole('button', { name: 'Read the file' }).click();
    await page.getByLabel(/^hb panel/).selectOption({ label: 'Haemogram, demo' });
    await looksRight(page, 'lab-ask');
    await page.getByRole('button', { name: 'Read the file' }).click();
    await page.getByLabel(/comes in "DM"/).selectOption({ label: 'The same unit, only written in another way' });
    await page.getByRole('button', { name: 'Read the file' }).click();
    await expect(done(page)).toContainText('No doctor sees them yet');
    await page.getByRole('button', { name: 'What needs a look: report KL-2001' }).click();
    await expect(page.getByText('No tube with this number went to this laboratory', { exact: false })).toBeVisible();
    await looksRight(page, 'lab-file');

    await page.getByRole('button', { name: 'One month on paper' }).click();
    await expect(page.getByRole('heading', { name: 'Each test' })).toBeVisible();
    await looksRight(page, 'lab-month');

    await page.goto('/centre/patients');
    await page.getByLabel('Name, phone, ID or file number').fill('Refilwe Tau');
    await page.getByRole('button', { name: 'Find', exact: true }).first().click();
    await page.getByRole('button', { name: /^Open the file of Refilwe/ }).filter({ visible: true }).first().click();
    await page.waitForURL(/patients\/[0-9a-f-]{36}/);
    await page.goto(`/centre/tests/patients/${page.url().match(/[0-9a-f-]{36}/)![0]}`);
    await expect(page.getByText('Two units. Do not compare the numbers.')).toBeVisible();
    await page.getByLabel('Find a test').fill('fbc');
    await expect(page.getByRole('button', { name: 'Full blood count (FBC)' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Cholesterol' })).toHaveCount(0);
    await looksRight(page, 'lab-beside');
});

test('HQ writes the names of a test, and another person types who has read them', async ({ page, browser }) => {
    test.setTimeout(180_000);
    const [one, two] = [number(), number()];
    const name = `Demo test ${one.slice(4)}`;
    execFileSync('php', ['artisan', 'hq:add', one, 'Naledi Mokoena', 'hq-super-admin']);
    execFileSync('php', ['artisan', 'hq:add', two, 'Pieter Botha', 'hq-country-manager']);
    const enter = async (p: typeof page, phone: string) => {
        await signIn(p, phone);
        await p.getByRole('button', { name: /^HQ/ }).click();
        await setUpSecondStep(p);
        await p.getByRole('button', { name: /^HQ/ }).click();
    };
    await enter(page, one);
    await page.goto('/hq/countries/XT');
    await page.getByRole('button', { name: 'Open the names' }).click();
    await page.getByRole('button', { name: 'Add a test' }).click();
    await page.getByLabel('Name that most people use').fill(name);
    await page.getByLabel(/^Other names and short names/).fill(`DT ${one.slice(4)}, Panel ${one.slice(4)}`);
    await page.getByLabel(/^Where does it stand/).fill('Made up for this test');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('No centre sees it yet');
    const other = await someone(browser);
    await enter(other, two);
    await other.goto('/hq/countries/XT/tests');
    await other.getByRole('button', { name: `Somebody has read it: ${name}` }).click();
    await other.getByLabel('Who has read it?').fill('Made-up Person');
    await other.getByLabel('What does this person do there?').fill('Demo, not a real reader');
    await looksRight(other, 'lab-hq');
    await other.getByRole('button', { name: 'Centres may use it' }).click();
    await expect(done(other)).toContainText('Centres can use it now');
});
