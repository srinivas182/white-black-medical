import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
async function enter(page: Page, phone: string, centre: string): Promise<void> {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('every result is compared, a person says why, and quality signs', async ({ page }) => {
    test.setTimeout(240_000);
    const [owner, lead] = [number(), number()];
    const centre = `Pilot ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--lab-trial=${lead}`], { timeout: 180_000 });
    await enter(page, lead, centre);
    await menu(page, 'Compare lab');
    await expect(page.getByRole('heading', { name: '1 result could change the care' })).toBeVisible();
    await looksRight(page, 'pilot-lab');

    // The one that could change the care stands first, and wants words.
    const first = page.getByTestId('pair').first();
    await expect(first).toContainText('Could change the care');
    await first.getByRole('button', { name: /^Say why/ }).click();
    await first.getByRole('button', { name: 'Another machine or method' }).click();
    await first.getByRole('button', { name: 'Write it down' }).click();
    await expect(first.getByText('It could change the care. Write what you found.')).toBeVisible();
    await looksRight(page, 'pilot-why');
    await first.getByLabel(/^In a few words/).fill('Tested once more, both are at the edge');
    await first.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Settled');

    // Theirs first, then ours.
    await press(page, 'Only in ours');
    const ours = page.getByTestId('pair').filter({ hasText: 'Sugar' }).first();
    await expect(ours.getByText('Ours', { exact: true })).toHaveCount(0);
    await ours.getByRole('button', { name: /^Compare/ }).click();
    await ours.getByLabel(/^Sugar/).fill('9.4');
    await ours.getByRole('button', { name: 'Compare', exact: true }).click();
    await expect(done(page)).toContainText('Both say the same');

    // Nothing is open for sugar, so quality signs it.
    await press(page, 'Sign Sugar');
    const sugar = page.getByTestId('trial-test').filter({ hasText: 'Sugar' });
    await sugar.getByLabel('I looked at the results and at every difference').check();
    await sugar.getByRole('button', { name: 'Sign with my name' }).click();
    await expect(done(page)).toContainText('Signed. Our program leads for this test');
    await expect(sugar.getByText('Signed. Ours leads')).toBeVisible();

    // A list of the old system with columns that nobody knows.
    await press(page, 'Read a list');
    await page.getByLabel(/^Results of the other system/).setInputFiles({ name: 'old.csv', mimeType: 'text/csv', buffer: Buffer.from('Nr;What;Says\nOLD99;Kalium;4.4\n') });
    await press(page, 'Read the list');
    await page.getByRole('combobox', { name: /^Number on the tube/ }).selectOption('0');
    await page.getByRole('combobox', { name: /^Test/ }).selectOption('1');
    await page.getByRole('combobox', { name: /^Result/ }).selectOption('2');
    await press(page, 'Read the list');
    await expect(page.getByText(/^The other system uses names that are new to us/)).toBeVisible();
    await looksRight(page, 'pilot-list');
    await page.getByLabel(/^kalium/).selectOption({ label: 'Kidney and salts: Potassium' });
    await press(page, 'Read the list');
    await expect(done(page)).toContainText('One result is read');
    await press(page, 'Paper');
    await expect(page.getByRole('heading', { name: 'Laboratory: two systems side by side' })).toBeVisible();
    await looksRight(page, 'pilot-paper');
});

test('the owner sees laboratory and claims on one page', async ({ page }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Leave ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--lab-trial=', '--claims=', '--link', '--answers', '--trial'], { timeout: 180_000 });
    await enter(page, owner, centre);
    await menu(page, 'Compare lab');
    await press(page, 'With claims');
    await expect(page.getByRole('heading', { name: 'The laboratory has something urgent' })).toBeVisible();
    await expect(page.getByText('Laboratory: Kidney and salts')).toBeVisible();
    await looksRight(page, 'pilot-both');
});
