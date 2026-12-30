import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('one bill for a stay: compared, closed, paid in parts, and read by the patient', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, patient] = [number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', '--coming=', `--stay-bill=${patient}`]);
    await come(page, owner, centre);
    await page.goto('/centre/stay-bills');
    await expect(page.getByRole('heading', { name: '3 stays have no bill yet' })).toBeVisible();
    await expect(page.getByText('An open bill never keeps anybody in hospital', { exact: false })).toBeVisible();
    await looksRight(page, 'staybill-board');
    await page.getByRole('button', { name: /^Open the bill of the stay of Johan Botha/ }).click();

    // The desk has made a bill in these days, and the program found the nights.
    await expect(page.getByText('Doctor visit')).toBeVisible();
    await expect(page.getByTestId('final-line')).toHaveCount(2);
    await page.getByLabel('Add something').selectOption({ label: 'Material for an operation' });
    await page.getByRole('button', { name: 'Save the draft' }).click();
    await expect(page.getByText('Write why it stands on the bill.')).toBeVisible();
    await page.getByLabel(/^Why\?/).fill('Written on the paper of the theatre');
    await looksRight(page, 'staybill-write');
    await page.getByRole('button', { name: 'Save the draft' }).click();
    await expect(done(page)).toContainText('The draft is saved');
    await page.getByRole('button', { name: /^Close it: / }).click();
    await expect(page.getByText('Compare every line first, and tick it.')).toBeVisible();
    await page.getByRole('checkbox', { name: 'I have compared every line' }).click();
    await page.getByRole('checkbox', { name: /^I have looked at the other bill/ }).click();
    await looksRight(page, 'staybill-close');
    await page.getByRole('button', { name: /^Close it: / }).click();
    await expect(done(page)).toContainText('Nothing went out by itself');
    await page.getByRole('button', { name: 'Offer to pay in parts' }).click();
    await page.getByRole('button', { name: 'On paper, signed here' }).click();
    await looksRight(page, 'staybill-closed');
    await page.getByRole('button', { name: 'The plan counts now' }).click();
    await expect(done(page)).toContainText('The plan counts now');

    // What has no price stops it until somebody has answered.
    await page.goto('/centre/stay-bills');
    await page.getByRole('button', { name: /^Open the bill of the stay of Palesa Radebe/ }).click();
    await expect(page.getByText('Something has no price. Say for each one what happens with it.')).toBeVisible();
    await looksRight(page, 'staybill-hole');
    await page.getByLabel(/^What happens with it\?/).fill('We do not charge it');
    await page.getByRole('button', { name: 'Save the draft' }).click();
    await expect(page.getByRole('button', { name: /^Close it: / })).toBeVisible();

    const me = await someone(browser);
    await signIn(me, patient);
    await me.getByLabel('Your birth date').fill('1986-05-17');
    await me.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(me.getByLabel('Your birth date')).toHaveCount(0);
    await me.goto('/me/money');
    await me.getByRole('button', { name: /Nomvula/ }).first().click();
    await expect(me.getByText(/^Your stay from /)).toBeVisible();
    await expect(me.getByText(/^We told you before: /)).toBeVisible();
    await looksRight(me, 'staybill-mine');
});
