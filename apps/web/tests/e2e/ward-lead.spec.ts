import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('a ward manager sees who is missing, asks, looks after risks and writes the numbers of the hospital', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, manager, nurse, second, doctor] = [number(), number(), number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', `--round=${doctor}`, `--nurse=${nurse}`, `--lead=${manager}`, '--shelf', `--cupboards=${second}`]);
    await come(page, manager, centre);
    await page.goto('/centre/beds/lead');
    await expect(page.getByRole('heading', { name: 'Staff against need' })).toBeVisible();
    await expect(page.getByText('Whether a ward is safe, a person decides.', { exact: false })).toBeVisible();
    await looksRight(page, 'lead-board');
    await page.getByRole('button', { name: 'Ward A', exact: true }).click();

    await page.getByRole('button', { name: /^Show the next shifts/ }).click();
    // Somebody who did not come is here after all.
    await page.getByRole('button', { name: /^Is here: Busi Ngcobo/ }).click();
    await expect(done(page)).toContainText('This person counts again');
    await page.getByRole('button', { name: /^Who can come: .*Ward A|^Who can come: / }).first().click();
    await expect(page.getByText('You ask, they decide.')).toBeVisible();
    await looksRight(page, 'lead-ask');
    await page.getByRole('button', { name: 'Says no: David Naidoo' }).click();
    await expect(done(page)).toContainText('Nobody has to say why');
    await page.getByRole('button', { name: 'Says yes: Anna Fourie' }).click();
    await expect(done(page)).toContainText('Planned');
    await expect(page.getByRole('button', { name: 'Says yes: Anna Fourie' })).toHaveCount(0);

    await page.goto('/centre/beds/lead/rules');
    await expect(page.getByRole('heading', { name: '4 of 5 count' })).toBeVisible();
    await looksRight(page, 'lead-rules');
    await page.getByRole('button', { name: 'Change the levels of care' }).click();
    await page.getByLabel(/people for one nurse/).first().fill('0');
    await page.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(page.getByText('A whole number from 1 to 60.')).toBeVisible();
    await page.getByLabel(/people for one nurse/).first().fill('5');
    await looksRight(page, 'lead-care-form');
    await page.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(done(page)).toContainText('Until then nothing changes');
    await expect(page.getByText('You wrote it. Somebody else has to read and sign it.').first()).toBeVisible();

    // The nurse at the bed.
    const ward = await (await browser.newContext()).newPage();
    await come(ward, nurse, centre);
    await ward.goto('/centre/beds/lead');
    await expect(ward.getByRole('button', { name: /^Who can come/ })).toHaveCount(0);
    await ward.getByRole('button', { name: 'Somebody is needed' }).click();
    const bed = ward.getByRole('listitem').filter({ hasText: 'He forgets to ring' }).filter({ has: ward.getByRole('button', { name: /^Care and risks: / }) }).first();
    await bed.getByRole('button', { name: /^Care and risks: / }).click();
    await expect(ward.getByText('Look again now')).toBeVisible();
    await looksRight(ward, 'lead-bed');
    await ward.getByRole('button', { name: 'Looked again: Falls' }).click();
    await ward.getByLabel('What do you see now?').fill('He rings now, and still sways when he gets up');
    await ward.getByRole('button', { name: 'I have looked' }).click();
    await expect(done(ward)).toContainText('Looked at');
    await expect(ward.getByText('Look again now')).toHaveCount(0);
    await ward.getByRole('button', { name: 'Write a risk' }).click();
    await ward.getByRole('button', { name: 'Own room' }).click();
    await ward.getByLabel('What do you see?').fill('Until the laboratory has answered');
    await ward.getByRole('button', { name: 'Write it at the bed' }).click();
    await expect(done(ward)).toContainText('The risk stands at this bed');
    await ward.getByRole('button', { name: /^Choose: Much/ }).click();
    await expect(done(ward)).toContainText('It counts for the number of nurses now');
});
