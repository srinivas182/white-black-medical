import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

/** Opens Launch as a super admin. */
async function atLaunch(page: Page) {
    const boss = number();
    execFileSync('php', ['artisan', 'hq:add', boss, 'Lindiwe Maseko']);
    await signIn(page, boss);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await menu(page, 'Launch');
}
const door = (page: Page, name: string) => page.getByRole('article').filter({ has: page.getByRole('heading', { name, exact: true }) });

test('HQ ticks the list, and sees which new centre needs a call', async ({ page }) => {
    test.setTimeout(120_000);
    const [good, bad] = [number(), number()];
    const sad = `Aardvark Clinic ${bad.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', good, `Aloe Clinic ${good.slice(5)}`]);
    execFileSync('php', ['artisan', 'demo:centre', bad, sad]);
    execFileSync('php', ['artisan', 'demo:launch', good]);
    execFileSync('php', ['artisan', 'demo:launch', bad, '--trouble']);
    await atLaunch(page);
    const web = door(page, 'The website for all centres');
    await expect(web.getByRole('button', { name: /^Say yes/ })).toHaveCount(0);
    // On a test system with many centres it can stand further down.
    const more = page.getByRole('button', { name: /^Show \d+ more$/ });
    if (await more.isVisible()) await more.click();
    const row = page.getByRole('listitem').filter({ hasText: sad }).first();
    await expect(row).toContainText('A booking failed on our side');
    await expect(row).toContainText('People find no free time');
    await looksRight(page, 'launch-days');

    const show = web.getByRole('button', { name: /^Show the list/ });
    if (await show.isVisible()) await show.click();
    const tick = web.getByRole('button', { name: 'Tick: The help team is trained' });
    if (await tick.isVisible()) {
        await tick.click();
        await web.getByRole('button', { name: 'Tick it' }).click();
        await expect(web.getByText('Write who confirmed it, and when.')).toBeVisible();
        await web.getByLabel('Who confirmed it, and when?').fill('Naledi, today');
        await web.getByRole('button', { name: 'Tick it' }).click();
        await expect(done(page)).toContainText('Ticked');
    }

    // Help begins with this page.
    await page.getByRole('button', { name: 'Ask me' }).click();
    await expect(page.getByRole('heading', { name: 'About this page' })).toBeVisible();
    await page.getByRole('button', { name: 'We must stop' }).click();
    await looksRight(page, 'launch-help');
    await page.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(page.getByRole('dialog')).toHaveCount(0);
});

test('an open door says what is not true any more, and one person can stop', async ({ page }, info) => {
    test.setTimeout(120_000);
    // There is one first door for the whole system, and two sizes run at the same time against it.
    test.skip(info.project.name === 'laptop', 'The small phone does it in the same job.');
    const owner = number();
    execFileSync('php', ['artisan', 'demo:centre', owner, `Baobab Clinic ${owner.slice(5)}`]);
    execFileSync('php', ['artisan', 'demo:launch', owner, '--open']);
    await atLaunch(page);
    const first = door(page, 'The first centre');
    await expect(first.getByText('Not true now:')).toBeVisible();
    await expect(first.getByRole('button', { name: /^Say yes/ })).toHaveCount(0);
    await looksRight(page, 'launch');
    await first.getByRole('button', { name: 'Stop: The first centre' }).click();
    await first.getByRole('button', { name: 'Stop now' }).click();
    await expect(first.getByText('Say why in a few words.')).toBeVisible();
    await first.getByLabel('Why do we stop?').fill('Bookings fail at one centre');
    await looksRight(page, 'launch-stop');
    await first.getByRole('button', { name: 'Stop now' }).click();
    await expect(done(page)).toContainText('Stopped');
    await expect(first.getByText('Bookings fail at one centre')).toBeVisible();
});

test('everybody can read that no app is needed', async ({ page }) => {
    await page.goto('/get-the-app');
    await expect(page.getByRole('heading', { name: 'The app comes soon' })).toBeVisible();
    await looksRight(page, 'launch-app');
    await page.getByRole('link', { name: 'Support' }).click();
    await expect(page.getByRole('heading', { name: 'Support', exact: true })).toBeVisible();
});
