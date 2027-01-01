import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await expect(page.getByRole('navigation').first()).toBeVisible();
}
const open = async (page: Page, who: string) => { await menu(page, 'Claims'); await page.getByRole('button', { name: 'Ready', exact: true }).click(); await press(page, new RegExp(`^Open the claim of ${who}`)); };

test('the link asks and sends, a refused claim comes back, and nothing goes out twice', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, clerk] = [number(), number()];
    const centre = `Link ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--claims=${clerk}`, '--link']);
    await enter(page, clerk, centre);

    // One tap, and the medical aid has it.
    await open(page, 'Nandi Sithole');
    await looksRight(page, 'link-ready');
    await press(page, 'Send it to the medical aid');
    await expect(page.getByRole('heading', { name: 'The medical aid has it' })).toBeVisible({ timeout: 15_000 });
    await expect(page.getByText(/^They say they pay/)).toBeVisible();
    await looksRight(page, 'link-has-it');

    // Refused, with the reason.
    await open(page, 'Pieter Swart');
    await press(page, 'Send it to the medical aid');
    await expect(page.getByText('The dependant code does not belong to this member.').first()).toBeVisible({ timeout: 15_000 });
    await looksRight(page, 'link-refused');

    // The line breaks. We ask first, and do not send again.
    await open(page, 'Aisha Khan');
    await press(page, 'Send it to the medical aid');
    await expect(page.getByText('No answer yet.')).toBeVisible({ timeout: 15_000 });
    await looksRight(page, 'link-waits');

    // Nobody answers for hours: a person decides.
    await open(page, 'Themba Zwane');
    await expect(page.getByRole('heading', { name: 'No answer', exact: true })).toBeVisible();
    await press(page, 'I have called them');
    await page.getByLabel('What did the medical aid say on the phone?').fill('They do not have it');
    await press(page, 'Go on by hand');
    await expect(done(page)).toContainText('Now you go on by hand');

    // A question about a member.
    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Nandi Sithole' }).filter({ visible: true }).first().click();
    await press(page, 'Medical aid');
    await press(page, 'Ask now');
    await expect(page.getByText(/Through the link, asked by Nomsa Zulu/)).toBeVisible({ timeout: 15_000 });
    await looksRight(page, 'link-asked');

    await menu(page, 'Claims');
    await press(page, 'The link works');
    await expect(page.getByRole('heading', { name: 'The link works' })).toBeVisible();
    await looksRight(page, 'link-board');

    // The owner sees the card with its test.
    const boss = await someone(browser);
    await enter(boss, owner, centre);
    await menu(boss, 'Integrations');
    await expect(boss.getByRole('heading', { name: 'Link to the medical aids' })).toBeVisible();
    await press(boss, 'Test Link to the medical aids');
    await expect(done(boss)).toBeVisible();
    await expect(done(boss)).toContainText('It works');
    await looksRight(boss, 'link-settings');
});

test('HQ sees which links work, and never a patient', async ({ page }) => {
    test.setTimeout(120_000);
    const phone = number();
    execFileSync('php', ['artisan', 'demo:centre', number(), `Line ${phone.slice(4)}`, '--claims=', '--link']);
    execFileSync('php', ['artisan', 'hq:add', phone, 'Lindiwe Test', 'hq-super-admin']);
    await signIn(page, phone);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await menu(page, 'Claims links');
    await expect(page.getByText(`Line ${phone.slice(4)}`).filter({ visible: true }).first()).toBeVisible();
    await expect(page.getByText('Themba')).toHaveCount(0);
    await looksRight(page, 'link-hq');
});
