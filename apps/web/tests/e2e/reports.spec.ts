import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

test('an owner opens a report, builds an own one, shares it, and takes the file', async ({ page }) => {
    test.setTimeout(180_000);
    const owner = number();
    const centre = `Reports ${owner.slice(4)}`;
    artisan('demo:centre', owner, centre, '--reports');
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Reports');
    await expect(page.getByRole('heading', { name: 'How is your centre doing?' })).toBeVisible();
    await expect(page.getByText('Too few', { exact: true })).toHaveCount(0);
    await looksRight(page, 'reports');

    await page.getByRole('button', { name: /^When do people wait long/ }).click();
    await expect(page.getByRole('heading', { name: 'Waiting time by time of day' })).toBeVisible();
    await looksRight(page, 'report-wait');
    await page.getByRole('button', { name: /show table/ }).click();
    await expect(page.getByRole('row', { name: /^09:00 \d+ min/ })).toBeVisible();

    // Build: each choice counts at once, and what does not fit moves along.
    if (await page.getByRole('button', { name: 'Change', exact: true }).isVisible()) await page.getByRole('button', { name: 'Change', exact: true }).click();
    await page.getByLabel('What to count').selectOption('visits');
    await expect(page).toHaveURL(/measure=visits/);
    await page.getByLabel('Split by').selectOption('age');
    await expect(page).toHaveURL(/split=age/);
    await expect(page.getByLabel('Which days').getByRole('option', { name: 'This month so far' })).toHaveCount(0);
    await page.getByLabel('Which days').selectOption('quarter');
    await expect(page).toHaveURL(/period=quarter/);
    await expect(page.getByRole('row', { name: /^Under 5 Too few/ })).toBeVisible();
    await page.getByRole('button', { name: /show chart/ }).click();
    await expect(page.getByText(/Too few patients to show: Under 5/)).toBeVisible();
    await looksRight(page, 'report-build');
    await page.getByLabel('Sex').selectOption('female');
    await expect(page).toHaveURL(/female/);
    await expect(page.getByText(/Only: Women/)).toBeVisible();

    const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'File' }).click()]);
    expect(file.suggestedFilename()).toMatch(/^report-visits-age-.*\.csv$/);
    expect(readFileSync(await file.path(), 'utf8')).toContain('"Filters","Women"');

    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await page.getByRole('button', { name: 'Save the report' }).click();
    await expect(page.getByText('Give the report a name.')).toBeVisible();
    await page.getByLabel(/^Name of the report/).fill('Women by age');
    await page.getByRole('button', { name: 'Practice manager' }).click();
    await page.getByLabel('Send a message when it is ready').selectOption('month');
    await looksRight(page, 'report-save');
    await page.getByRole('button', { name: 'Save the report' }).click();
    await expect(done(page)).toContainText('The report is saved');
    await page.getByRole('button', { name: 'All reports' }).click();
    await expect(page.getByRole('button', { name: 'Open Women by age' })).toBeVisible();

    await page.getByRole('button', { name: 'Take part' }).click();
    await expect(done(page)).toContainText('Your centre counts too');
    await page.getByRole('button', { name: 'Stop taking part' }).click();
    await expect(done(page)).toContainText('We stopped counting');
});

test('HQ sees trends over many centres, and no centre', async ({ page }) => {
    test.setTimeout(120_000);
    artisan('demo:trends');
    const boss = number();
    artisan('hq:add', boss, 'Lindiwe Maseko', 'hq-data-analyst');
    await signIn(page, boss);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await menu(page, 'Trends');
    await expect(page.getByRole('heading', { name: /centres together/ })).toBeVisible();
    await expect(page.getByText(/Too few centres to show: Sat, Sun/)).toBeVisible();
    await looksRight(page, 'trends');
    await page.getByRole('button', { name: /^Hospitals together/ }).click();
    await expect(page.getByRole('heading', { name: /hospitals together$/ })).toBeVisible();
    await expect(page.getByText('2 months are closed', { exact: false })).toBeVisible();
    await looksRight(page, 'trends-hospitals');
});
