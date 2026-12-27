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

test('a doctor confirms the code, the desk asks, and a claim gets ready and goes out by hand', async ({ page: doctor, browser }) => {
    test.setTimeout(240_000);
    const [owner, clerk] = [number(), number()];
    const centre = `Claims ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--claims=${clerk}`]);
    const claims = await someone(browser);
    await enter(claims, clerk, centre);
    await menu(claims, 'Claims');
    await expect(claims.getByRole('heading', { name: '2 to repair' })).toBeVisible();
    await expect(claims.getByText('What is missing most')).toBeVisible();
    await looksRight(claims, 'claims-board');

    // The patient has not agreed yet, and nobody has asked the medical aid.
    await press(claims, /^Open the claim of Grace Molefe/);
    await expect(claims.getByRole('heading', { name: '2 to repair' })).toBeVisible();
    await expect(claims.getByText('The patient has not agreed')).toBeVisible();
    await looksRight(claims, 'claims-repair');
    await press(claims, 'Medical aid: The patient has not agreed');
    await press(claims, 'The patient says yes');
    await expect(claims.getByText('Choose how the patient said it.')).toBeVisible();
    await press(claims, 'Signed on paper');
    await press(claims, 'The patient says yes');
    await expect(done(claims)).toBeVisible();
    await claims.getByLabel('Surname and first letters').fill('Molefe G');
    await press(claims, 'Save');
    await expect(done(claims)).toContainText('Saved');
    await press(claims, 'By phone');
    await press(claims, 'Is a member');
    await press(claims, 'Enough for this visit');
    await claims.getByLabel(/^How much is left/).fill('900');
    await claims.getByLabel(/^Reference/).fill('BC 77');
    await press(claims, 'Write it down');
    await expect(done(claims)).toContainText('Written down');
    await expect(claims.getByText(/900(\.00)? left/).first()).toBeVisible();
    await looksRight(claims, 'claims-person');

    // Now it can be finished.
    await press(claims, 'All claims');
    await press(claims, /^Open the claim of Grace Molefe/);
    await expect(claims.getByRole('heading', { name: 'Everything is there' })).toBeVisible();
    await press(claims, 'The claim is ready');
    await expect(done(claims)).toContainText('The claim is ready');
    await press(claims, 'The claim on paper');
    await expect(claims.getByRole('heading', { name: 'Claim', exact: true })).toBeVisible();
    await expect(claims.getByText('Molefe G')).toBeVisible();
    await looksRight(claims, 'claims-paper');
    await press(claims, 'Back');
    await press(claims, 'Typed on the website of the medical aid');
    await press(claims, 'It is sent');
    await expect(claims.getByRole('heading', { name: 'Sent by hand' })).toBeVisible();
    await press(claims, 'The medical aid sent it back');
    await claims.getByLabel('What do they say?').fill('Wrong dependant code');
    await press(claims, 'Open it again');
    await expect(claims.getByText('The medical aid sent it back.', { exact: true })).toBeVisible();

    // The settings.
    await press(claims, 'All claims');
    await press(claims, 'Settings of claims');
    await claims.getByLabel('Code of Medical report').fill('demo9');
    await press(claims, 'Save Medical report');
    await expect(done(claims)).toContainText('Saved');
    await looksRight(claims, 'claims-setup');

    // The doctor.
    await enter(doctor, owner, centre);
    await menu(doctor, 'Claims');
    await expect(doctor.getByRole('heading', { name: '2 claims wait for your code' })).toBeVisible();
    await press(doctor, /^Open the claim of Thulani Mabaso/);
    await expect(doctor.getByText('Dry cough for a week, no fever')).toBeVisible();
    await doctor.getByLabel(/^Find a code/).fill('cough');
    await expect(doctor.getByRole('button', { name: /^QX1\.0/ })).toBeVisible();
    // Not exact enough on its own, so it is not offered.
    await expect(doctor.getByRole('button', { name: /^QX1 / })).toHaveCount(0);
    await looksRight(doctor, 'claims-codes');
    await doctor.getByRole('button', { name: /^QX1\.0/ }).click();
    await press(doctor, 'I confirm these codes');
    await expect(done(doctor)).toContainText('Confirmed');
    await expect(doctor.getByRole('heading', { name: 'Everything is there' })).toBeVisible();
});
