import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, signIn } from './people';

const words = 'green kettle nine rivers';
const code = async (page: import('@playwright/test').Page) => { await page.getByLabel('Code', { exact: true }).fill(await page.getByTestId('code').innerText()); await page.getByRole('button', { name: 'Sign in' }).click(); };

test('a patient chooses a password, uses it with a code once, and then alone on the own phone', async ({ page }) => {
    const phone = number();
    await signIn(page, phone);
    await expect(page).toHaveURL(/\/me$/);
    await page.goto('/my-sign-in');
    await page.getByRole('button', { name: 'Choose a password' }).click();
    await page.getByLabel(/New password/).fill('password123');
    await page.getByRole('button', { name: 'Save the password' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'easy to guess' })).toBeVisible();
    await page.getByLabel(/New password/).fill(words);
    await page.getByRole('button', { name: 'Save the password' }).click();
    await expect(done(page)).toContainText('Your new password works');
    await looksRight(page, 'my-sign-in');

    await page.getByRole('link', { name: 'Back' }).click();
    await page.context().clearCookies();
    const enter = async () => {
        await page.goto('/sign-in');
        await page.getByLabel('Phone number').fill(phone);
        await page.getByRole('button', { name: 'Continue' }).click();
        await page.getByLabel('Password', { exact: true }).fill(words);
    };
    await enter();
    await looksRight(page, 'sign-in-password');
    await page.getByRole('button', { name: 'Continue' }).click();
    await page.getByLabel('This is my own device').check();
    await looksRight(page, 'sign-in-second');
    await code(page);
    await expect(page).toHaveURL(/\/me$/);

    // Only the mark of the own device stays.
    await page.context().clearCookies({ name: /^(?!own_device).*/ });
    await enter();
    await page.getByRole('button', { name: 'Continue' }).click();
    await expect(page).toHaveURL(/\/me$/);
});

test('HQ adds a fingerprint and comes in with nothing else', async ({ page }) => {
    const phone = number();
    execFileSync('php', ['artisan', 'hq:add', phone, 'Key Tester']);
    const tools = await page.context().newCDPSession(page);
    await tools.send('WebAuthn.enable');
    await tools.send('WebAuthn.addVirtualAuthenticator', { options: { protocol: 'ctap2', transport: 'internal', hasResidentKey: true, hasUserVerification: true, isUserVerified: true, automaticPresenceSimulation: true } });

    await signIn(page, phone);
    await page.waitForURL((u) => !u.pathname.startsWith('/sign-in'));
    await page.goto('/hq');
    await expect(page.getByRole('heading', { name: 'Choose a password' })).toBeVisible();
    await looksRight(page, 'second-step-password');
    await page.getByLabel(/New password/).fill(words);
    await page.getByRole('button', { name: 'Save the password' }).click();
    // A password and a code are not enough for HQ.
    await expect(page.getByRole('heading', { name: 'Connect an authenticator app' })).toBeVisible();

    await page.goto('/my-sign-in');
    await page.getByRole('button', { name: 'Add this device' }).click();
    await expect(done(page)).toContainText('Fingerprint or face is ready');
    await page.context().clearCookies();
    await page.goto('/sign-in');
    await page.getByRole('button', { name: 'Fingerprint or face' }).click();
    await page.waitForURL((u) => !u.pathname.startsWith('/sign-in'));
    await page.goto('/hq');
    await expect(page).toHaveURL(/\/hq$/);

    // Taken out, it opens nothing any more.
    await page.goto('/my-sign-in');
    await page.getByRole('button', { name: /^Take .* out$/ }).click();
    await expect(done(page)).toContainText('It is taken out');
    await page.context().clearCookies();
    await page.goto('/sign-in');
    await page.getByRole('button', { name: 'Fingerprint or face' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'We do not know this fingerprint or face' })).toBeVisible();
});
