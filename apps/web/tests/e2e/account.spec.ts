import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

test('privacy, support and deleting open without a sign-in', async ({ page }) => {
    await page.goto('/privacy');
    await expect(page.getByRole('heading', { name: 'Your privacy' })).toBeVisible();
    await looksRight(page, 'open-privacy');
    await page.getByRole('link', { name: 'Support' }).click();
    await expect(page.getByRole('link', { name: /10177/ })).toBeVisible();
    await looksRight(page, 'open-support');
    await page.getByRole('link', { name: 'Delete my account' }).click();
    await expect(page.getByRole('heading', { name: 'This stays' })).toBeVisible();
    await looksRight(page, 'open-delete');
});

test('a person deletes the account, comes back and keeps it', async ({ page }) => {
    const phone = number();
    await signIn(page, phone);
    await page.waitForURL((u) => !u.pathname.startsWith('/sign-in'));
    await page.goto('/me/leave');
    await looksRight(page, 'me-leave');
    await page.getByRole('button', { name: 'Delete my account' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'tick the box' })).toBeVisible();
    await page.getByRole('checkbox', { name: 'I read what happens' }).check();
    await page.getByRole('button', { name: 'Delete my account' }).click();
    await expect(done(page)).toContainText('Your account is closed');
    await signIn(page, phone);
    await page.waitForURL((u) => !u.pathname.startsWith('/sign-in'));
    await page.goto('/me');
    await expect(page.getByRole('heading', { name: /^Your account is erased on/ })).toBeVisible();
    await looksRight(page, 'me-leave-soon');
    await page.getByRole('button', { name: 'Keep my account' }).click();
    await expect(done(page)).toContainText('You keep your account');
});

test('HQ sees the phone apps and sets how people reach us', async ({ page }) => {
    const phone = number();
    execFileSync('php', ['artisan', 'hq:add', phone, 'Lindiwe Maseko', 'hq-super-admin']);
    await signIn(page, phone);
    await page.getByRole('button', { name: /HQ/ }).first().click();
    await setUpSecondStep(page);
    await page.goto('/hq/apps');
    await expect(page.getByRole('heading', { name: 'Care app' })).toBeVisible();
    await looksRight(page, 'hq-apps');
    await page.getByRole('button', { name: 'Change Patient app' }).click();
    await page.getByLabel('Page in the App Store').fill('https://evil.example');
    await page.getByRole('button', { name: 'Save' }).first().click();
    await expect(page.getByRole('alert').filter({ hasText: 'not a page of the App Store' })).toBeVisible();
    await looksRight(page, 'hq-apps-change');
    await page.getByLabel('Email').fill('help@example.org');
    await page.getByRole('button', { name: 'Save' }).last().click();
    await expect(done(page)).toContainText('Saved');
});
