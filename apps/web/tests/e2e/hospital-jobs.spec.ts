import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('the ward asks, a porter looks at the band and goes, a tray is stopped, and everybody sees what holds somebody back', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, porter, helper] = [number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', '--round=', '--nurse=', '--day=', '--home', `--jobs=${porter}`, `--leaving=${helper}`]);
    await come(page, porter, centre);
    await page.goto('/centre/jobs');
    await expect(page.getByRole('heading', { name: '4 jobs wait' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Ask for something' })).toHaveCount(0);
    await looksRight(page, 'jobs-list');
    await page.getByRole('button', { name: /^I do it: Take a patient.*X-ray/ }).click();
    await expect(done(page)).toContainText('It is yours');
    const mine = page.getByRole('listitem', { name: /^Take a patient/ }).first();
    await mine.getByRole('button', { name: 'We go now' }).click();
    await expect(mine.getByText('Ask for the name and the birth date, and look at the band.', { exact: false })).toBeVisible();
    await looksRight(page, 'jobs-band');
    await mine.getByLabel('I asked for the name').check();
    await mine.getByRole('button', { name: 'We go now' }).click();
    await expect(done(page)).toContainText('Now you can go');
    await mine.getByRole('button', { name: /^Done: Take a patient/ }).click();
    await expect(done(page)).toContainText('Thank you');

    await page.goto('/centre/jobs/trays');
    await page.getByRole('group', { name: 'Which meal?' }).getByRole('button', { name: /^Lunch/ }).click();
    const [stop, wards] = [page.getByText('Stop. Leave nothing here, also no water.').first(), page.getByRole('group', { name: 'Which ward?' }).getByRole('button')];
    await expect(wards.first()).toBeVisible();
    for (const w of await wards.all()) if (!(await stop.isVisible())) await w.click();
    await expect(stop).toBeVisible();
    await looksRight(page, 'jobs-trays');
    for (const w of await wards.all()) if (!(await page.getByLabel('I asked the ward').first().isVisible())) await w.click();
    const ask = page.getByRole('listitem').filter({ hasText: 'Ask the ward first.' }).first();
    await expect(ask.getByRole('button', { name: /^Brought/ })).toBeDisabled();
    await ask.getByLabel('I asked the ward').check();
    await ask.getByRole('button', { name: /^Brought/ }).click();
    await expect(done(page)).toContainText('Brought');

    const other = await someone(browser);
    await come(other, helper, centre);
    await other.goto('/centre/jobs/leaving');
    await expect(other.getByRole('heading', { name: '3 people may go' })).toBeVisible();
    await looksRight(other, 'jobs-leaving');
    await other.getByRole('button', { name: /^Solved for .*: Waits for medicines/ }).click();
    await expect(done(other)).toContainText('Solved');
    await other.getByRole('button', { name: /^The way home: / }).first().click();
    await other.getByRole('button', { name: 'Write it down' }).click();
    await expect(other.getByText('Choose how this person comes home.')).toBeVisible();
    await other.getByRole('button', { name: 'Taxi or bus' }).click();
    await looksRight(other, 'jobs-ride');
    await other.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(other)).toContainText('Nobody was called or booked by it');
    await other.getByRole('button', { name: /^Ask a porter: / }).first().click();
    await other.getByRole('button', { name: 'Take a patient', exact: true }).click();
    await other.getByLabel('Where to?').fill('Main door');
    await looksRight(other, 'jobs-ask');
    await other.getByRole('button', { name: 'Put it on the list' }).click();
    await expect(done(other)).toContainText('It is on the list');

    const boss = await someone(browser);
    await come(boss, owner, centre);
    await boss.goto('/centre/jobs/setup');
    await boss.getByRole('button', { name: 'New reason' }).click();
    await boss.getByLabel('What can hold people back?').fill('Waits for a paper');
    await looksRight(boss, 'jobs-setup');
    await boss.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(done(boss)).toContainText('Saved');
});
