import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

test('HQ writes down a breach, follows the steps, practises and ends the access of somebody who left', async ({ page }) => {
    test.setTimeout(150_000);
    const [boss, leaver] = [number(), number()];
    const title = `Laptop ${boss.slice(4)} is gone`;
    const name = `Pieter ${leaver.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:protection']);
    execFileSync('php', ['artisan', 'hq:add', boss, 'Lindiwe Maseko']);
    execFileSync('php', ['artisan', 'hq:add', leaver, name, 'hq-support']);
    await signIn(page, boss);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await menu(page, 'Protection');
    await expect(page.getByRole('heading', { name: 'This server', exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Write down a breach' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Type a short title.')).toBeVisible();
    await page.getByLabel('Title').fill(title);
    await page.getByLabel('What happened?').fill('A laptop of support was stolen from a car. The disk was locked.');
    await page.getByRole('button', { name: /^Our own data/ }).click();
    await looksRight(page, 'protection-breach');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('The breach is written down');
    const card = page.getByRole('article').filter({ hasText: title });
    // Only the newest one is open by itself.
    const show = card.getByRole('button', { name: /^Show the steps/ });
    if (await show.isVisible()) await show.click();
    await card.getByRole('button', { name: 'Write down: Stop it' }).click();
    await card.getByRole('button', { name: 'Save the step' }).click();
    await expect(card.getByText('Say what was done.')).toBeVisible();
    await card.getByLabel('What was done?').fill('All sessions of this person ended.');
    await card.getByRole('button', { name: 'Save the step' }).click();
    await expect(done(page)).toContainText('The step is done');
    await expect(card.getByText('4 to go')).toBeVisible();
    await looksRight(page, 'protection');

    await page.getByRole('button', { name: /^Write down a practice: Both backup keys/ }).click();
    await page.getByLabel('How long').fill('10');
    await page.getByLabel('What did you see, and what has to change?').fill('Both are there.');
    await page.getByRole('button', { name: 'Save the practice' }).click();
    await expect(done(page)).toContainText('The practice is written down');

    // A field to search comes only when there are many.
    const find = page.getByLabel('Find a person of HQ');
    if (await find.isVisible()) await find.fill(name);
    await page.getByRole('button', { name: `End the access of ${name}` }).filter({ visible: true }).click();
    await page.getByLabel('Why?').fill('Works somewhere else now');
    await looksRight(page, 'protection-end');
    await page.getByRole('button', { name: 'End the access now' }).click();
    await expect(done(page)).toContainText('cannot come in any more');
    await expect(page.getByText(name)).toHaveCount(0);
});

test('after signing out, the back button shows nobody the last patient', async ({ page }) => {
    test.setTimeout(90_000);
    const phone = number();
    const centre = `Shared ${phone.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', phone, centre]);
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Sipho Khumalo' }).filter({ visible: true }).first().click();
    await expect(page.getByRole('heading', { name: /Sipho Khumalo/ }).first()).toBeVisible();
    await page.goto('/start');
    await page.getByRole('button', { name: 'Sign out', exact: true }).click();
    await expect(page.getByRole('heading', { name: /sign in/i }).first()).toBeVisible();

    for (let i = 0; i < 4; i++) {
        await page.goBack().catch(() => null);
        await page.waitForLoadState('networkidle');
        await expect(page.getByText('Sipho Khumalo')).toHaveCount(0);
    }
});
