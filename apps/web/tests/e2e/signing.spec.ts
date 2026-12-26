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

test('a pathologist signs usual results together, the others one by one, and the doctor reads the words', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, doctor] = [number(), number()];
    const centre = `Sign ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--sign=${doctor}`]);
    await enter(page, doctor, centre);
    await menu(page, 'Laboratory');
    await press(page, 'Sign results');
    await expect(page.getByRole('heading', { name: 'One by one', exact: true })).toBeVisible();
    await looksRight(page, 'sign-desk');

    // Nothing is ticked beforehand, and the name counts only after comparing.
    const group = page.getByRole('list', { name: 'Sugar, as usual' });
    await expect(page.getByRole('button', { name: 'Tap the lines you looked at' }).first()).toBeDisabled();
    await group.getByLabel('Sugar of Nomsa Dlamini').check();
    await group.getByLabel('Sugar of Pieter Botha').check();
    await press(page, 'Sign 2 results');
    await expect(page.getByText('Look at each line, then tick the box.')).toBeVisible();
    await page.getByLabel('I have compared each one with the list of the machine').first().check();
    await looksRight(page, 'sign-group');
    await press(page, 'Sign 2 results');
    await expect(done(page)).toContainText('2 results are signed');
    await expect(page.getByText('Nomsa Dlamini')).toHaveCount(0);

    // One that is not as usual, with an own sentence of the laboratory.
    await press(page, 'Open Kidney and salts of Thabo Molefe');
    await expect(page.getByText('Take a good look:')).toBeVisible();
    await press(page, 'Repeat');
    await expect(page.getByLabel(/^Your words for the doctor/)).toHaveValue('Please repeat this test in two weeks.');
    await page.getByLabel('Name, tube and values are the same as on the machine').check();
    await looksRight(page, 'sign-one');
    await press(page, 'Sign it');
    await expect(done(page)).toContainText('Released');

    // It could not wait, so the signature comes later.
    await press(page, 'Sign Kidney and salts of Vusi Mabaso');
    await expect(page.getByRole('heading', { name: 'Your signature is missing' })).toBeVisible();
    await press(page, 'Sign it');
    await expect(done(page)).toContainText('Signed');
    await expect(page.getByRole('list', { name: 'Signatures' })).toContainText('Anika van Wyk, pathologist');

    // A new sentence.
    await page.goto('/centre/bench/sign');
    await press(page, 'Add a sentence');
    await press(page, 'Save the sentence');
    await expect(page.getByText('Type a short name for it.')).toBeVisible();
    await page.getByLabel('Short name').fill('Fasting');
    await page.getByLabel(/^The sentence/).fill('Was the patient fasting? Please tell us.');
    await press(page, 'Save the sentence');
    await expect(done(page)).toContainText('Saved');

    // The doctor reads the words with the name under them.
    const other = await someone(browser);
    await enter(other, owner, centre);
    await menu(other, 'Tests');
    await press(other, 'Read Kidney and salts of Thabo Molefe');
    await expect(other.getByRole('list', { name: 'Signatures' })).toContainText('Please repeat this test in two weeks.');
    await looksRight(other, 'sign-letter');

    // The laboratory decides who signs.
    await menu(other, 'Tests');
    await press(other, 'Laboratories and tests');
    await press(other, 'Result of Sugar');
    await expect(other.getByRole('heading', { name: 'Who signs' })).toBeVisible();
    await press(other, 'Only a pathologist');
    await expect(other.getByText('A result that cannot wait goes out before that.', { exact: false })).toBeVisible();
    await looksRight(other, 'sign-rule');
});
