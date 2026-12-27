import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
const today = (add = 0) => { const d = new Date(Date.now() + add * 86_400_000); return new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Johannesburg' }).format(d); };

test('a mistake gets a cause, a person and proof, and somebody else closes it', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [boss, lead] = [number(), number()];
    const centre = `Quality ${boss.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', boss, centre, `--lab-quality=${lead}`]);
    await signIn(page, lead);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Lab quality');
    await expect(page.getByText(/of 100 results were in time in 30 days/)).toBeVisible();
    await looksRight(page, 'lab-quality-board');

    // From a refused tube to a repair.
    await press(page, /^Refused tubes/);
    await press(page, /^Repair: tube DQR11/);
    await page.getByLabel(/^What has to become better/).fill('');
    await press(page, 'Open the repair');
    await expect(page.getByRole('alert').filter({ hasText: /./ }).first()).toBeVisible();
    await page.getByLabel(/^What has to become better/).fill('Every tube has its label');
    await page.getByLabel('Until').fill(today(7));
    await looksRight(page, 'lab-quality-new');
    await press(page, 'Open the repair');
    await expect(page.getByRole('heading', { name: 'Every tube has its label' })).toBeVisible();

    // No proof before a cause.
    await expect(page.getByRole('button', { name: 'It is done' })).toHaveCount(0);
    await page.getByRole('button', { name: /paper|form/i }).first().click();
    await page.getByLabel(/^What happened\?/).fill('Labels were printed after the tubes were taken');
    await page.getByLabel(/^What do we change/).fill('Print the label first, beside the patient');
    await looksRight(page, 'lab-quality-cause');
    await press(page, 'Save');
    await expect(page.getByRole('heading', { name: 'What the numbers say' })).toBeVisible();
    await page.getByLabel('What shows that it worked?').fill('No tube without a label since then');
    await press(page, 'It is done');
    await expect(page.getByText('Whoever did it cannot close it', { exact: false })).toBeVisible();
    await expect(page.getByRole('button', { name: /Close it/ })).toHaveCount(0);
    await looksRight(page, 'lab-quality-proof');
    const repair = page.url();

    // A method of the laboratory.
    await press(page, 'Lab quality');
    await press(page, 'Methods');
    await expect(page.getByText('Tests without a method:')).toBeVisible();
    await looksRight(page, 'lab-methods');
    await press(page, /^New/);
    await page.getByLabel('Name').fill('Blood count');
    await page.getByLabel('Blood count').last().check();
    await page.getByLabel(/^How it is done here/).fill('Demo text.\n1. Turn the tube eight times.');
    await looksRight(page, 'lab-method-new');
    await press(page, 'Save it for approval');
    await expect(page.getByText('You wrote it. Somebody else has to read and approve it.')).toBeVisible();
    const method = page.url();
    await page.goto('/centre/lab-quality/paper');
    await expect(page.getByText('It is no certificate', { exact: false })).toBeVisible();
    await looksRight(page, 'lab-quality-paper');

    // The second person.
    const second = await someone(browser);
    await signIn(second, boss);
    await second.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(second);
    await second.getByRole('button', { name: new RegExp(centre) }).click();
    await second.goto(repair);
    await press(second, 'Not enough');
    await press(second, 'Back');
    await looksRight(second, 'lab-quality-judge');
    await press(second, 'Yes, it worked. Close it');
    await expect(second.getByText(/looked at it and closed it/)).toBeVisible();
    await second.goto(method);
    await second.getByLabel(/^Counts until/).fill(today(300));
    await press(second, 'Approve it');
    await expect(second.getByText('Read all of it first.')).toBeVisible();
    await second.getByLabel('I have read all of it, and it is how we work').check();
    await looksRight(second, 'lab-method-approve');
    await press(second, 'Approve it');
    await expect(done(second)).toContainText('Version 1 counts now');
    await expect(second.getByRole('heading', { name: /have not read it/ })).toBeVisible();
    await looksRight(second, 'lab-method-readers');

    // Now the lead is asked to read it.
    await page.goto(method);
    await page.getByLabel('I have read all of it, and I understand it').check();
    await press(page, 'I have read it');
    await expect(page.getByText(/^You read it/)).toBeVisible();
});
