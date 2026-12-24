import { execFileSync } from 'node:child_process';
import { randomInt } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { fits } from './checks';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

test('HQ opens a centre, the owner invites a nurse, and access ends at once', async ({ browser }) => {
    test.setTimeout(90_000);
    const [hqPhone, ownerPhone, nursePhone] = [number(), number(), number()];
    const centre = `Khanya Family Practice ${randomInt(1000, 9999)}`;
    execFileSync('php', ['artisan', 'hq:add', hqPhone, 'Lindiwe Maseko']);

    const hq = await someone(browser);
    await signIn(hq, hqPhone, true);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(hq, true);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await menu(hq, 'New');
    await hq.getByLabel('Name of the centre').fill(centre);
    await hq.getByLabel('Name of the owner').fill('Dr Khanya Mbeki');
    await hq.getByLabel('Phone of the owner').fill('12');
    await hq.getByRole('button', { name: 'Open this centre' }).click();
    await expect(hq.getByRole('alert').filter({ hasText: 'Check the number' })).toBeVisible();
    await looksRight(hq, 'hq-new-centre');
    await hq.getByLabel('Phone of the owner').fill(ownerPhone);
    await hq.getByRole('button', { name: 'Open this centre' }).click();
    await expect(done(hq)).toContainText(`${centre} is open`);
    await looksRight(hq, 'hq-centres');

    const owner = await someone(browser);
    await signIn(owner, ownerPhone);
    await looksRight(owner, 'places');
    await owner.getByRole('button', { name: centre }).click();
    await setUpSecondStep(owner);
    await owner.getByRole('button', { name: centre }).click();
    await expect(owner.getByRole('heading', { name: 'Good to see you, Khanya' })).toBeVisible();
    await owner.getByRole('button', { name: 'Invite someone' }).click();
    await owner.getByLabel('Name').fill('Thandi Radebe');
    await owner.getByLabel('Phone number').fill(nursePhone);
    await owner.getByLabel('Roles').fill('nurse');
    await owner.getByRole('button', { name: 'Nurse', exact: true }).click();
    await looksRight(owner, 'team-invite');
    await owner.getByRole('button', { name: 'Invite', exact: true }).click();
    await expect(done(owner)).toContainText('Thandi Radebe can sign in now');

    const nurse = await someone(browser);
    await signIn(nurse, nursePhone);
    await nurse.getByRole('button', { name: centre }).click();
    await setUpSecondStep(nurse);
    await nurse.getByRole('button', { name: centre }).click();
    await expect(nurse.getByRole('heading', { name: 'Good to see you, Thandi' })).toBeVisible();
    await expect(nurse.getByRole('button', { name: 'Team' })).toHaveCount(0);
    await looksRight(nurse, 'nurse-home');

    await menu(owner, 'My day');
    await expect(owner.getByText('Nurse').first()).toBeVisible();
    await looksRight(owner, 'centre-home');
    await menu(owner, 'Activity');
    await expect(owner.getByText('invited Thandi Radebe as Nurse')).toBeVisible();
    await looksRight(owner, 'activity');
    await menu(owner, 'Team');
    await looksRight(owner, 'team');
    await owner.getByRole('button', { name: 'Stop access of Thandi Radebe' }).filter({ visible: true }).click();
    await owner.getByRole('button', { name: 'Yes, stop' }).filter({ visible: true }).click();
    await expect(done(owner)).toContainText('Access of Thandi Radebe is stopped');

    // Without a place to work she lands on her own page, not in the centre.
    await nurse.goto('/centre');
    await expect(nurse).toHaveURL(/\/me$/);
    await Promise.all([hq, owner, nurse].map((p) => p.context().close()));
});

test('a patient signs in and adds a child', async ({ page }) => {
    await signIn(page, number());
    await expect(page.getByRole('heading', { name: 'Tell us who you are' })).toBeVisible();
    await page.getByRole('button', { name: 'Save this person' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'Type the first name.' })).toBeVisible();
    await looksRight(page, 'me-first');
    const fill = async (first: string, date: string) => {
        await page.getByLabel('First name').fill(first);
        await page.getByLabel('Last name').fill('Khumalo');
        await page.getByLabel('Birth date').fill(date);
        await page.getByRole('button', { name: 'Save this person' }).click();
    };
    await fill('Lerato', '1992-03-14');
    await expect(done(page)).toContainText('Lerato is added');
    await page.getByRole('button', { name: 'Add a person' }).click();
    await fill('Amo', '2020-05-02');
    await expect(page.getByText('Amo Khumalo')).toBeVisible();
    await looksRight(page, 'me');
    await page.getByRole('button', { name: 'Larger text' }).click();
    await fits(page);
});
