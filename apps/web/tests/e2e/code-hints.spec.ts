import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

test('a doctor sees why a code fits, takes one, refuses one, and teaches with an example', async ({ page }) => {
    test.setTimeout(240_000);
    const [owner, clerk] = [number(), number()];
    const centre = `Codes ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--claims=${clerk}`, '--codes']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Claims');

    // The note says it all: the words that fit, one tap, and nothing was taken before.
    await press(page, /^Open the claim of Thulani Mabaso/);
    const help = page.getByRole('region', { name: 'Help with codes' });
    await expect(help.getByText('Your note says')).toBeVisible();
    await expect(help).toContainText('cough, dry');
    await expect(help).toContainText('We never look at what a code pays');
    await expect(help.getByRole('listitem', { name: 'QX1.1' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Take QX1.0 out' })).toHaveCount(0);
    await looksRight(page, 'codes-take');
    await press(page, 'Take QX1.0');
    await expect(page.getByText('QX1.0', { exact: true }).first()).toBeVisible();
    await press(page, 'I confirm these codes');
    await expect(done(page)).toContainText('Confirmed');

    // The note does not say which ear, and it is not sure.
    await press(page, 'All claims');
    await press(page, /^Open the claim of Bheki Cele/);
    await expect(help.getByText('Your note is not sure.')).toBeVisible();
    await expect(help).toContainText('Your note does not say: left, right.');
    await looksRight(page, 'codes-which');
    await press(page, 'Not QX5.0');
    await looksRight(page, 'codes-refuse');
    await press(page, 'It is something else');
    await expect(help.getByRole('listitem', { name: 'QX5.0' })).toHaveCount(0);
    await press(page, 'Take QX5.1');
    await press(page, 'I confirm these codes');
    await expect(done(page)).toContainText('Confirmed');

    // The numbers, and a lesson for colleagues.
    await press(page, 'All claims');
    await press(page, 'Help with codes');
    await expect(page.getByRole('heading', { name: /of the time a proposal was taken/ })).toBeVisible();
    await expect(page.getByText('Each doctor', { exact: true }).first()).toBeVisible();
    await looksRight(page, 'codes-numbers');
    await press(page, 'Write an example');
    await page.getByLabel(/^When a note says/).fill('Pain in the left ear after swimming');
    await page.getByLabel(/^Then take/).fill('ear pain');
    await press(page, /^QX5\.0/);
    await page.getByLabel(/^Why this one/).fill('Always say which ear.');
    await looksRight(page, 'codes-example');
    await press(page, 'Sign the example');
    await expect(page.getByText('Never copy the note of a patient.')).toBeVisible();
    await page.getByRole('checkbox', { name: /made up/ }).check();
    await press(page, 'Sign the example');
    await expect(done(page)).toBeVisible();
    await expect(page.getByText('Pain in the left ear after swimming')).toBeVisible();
    await press(page, 'Take the example out: Pain in the left ear after swimming');
    await expect(page.getByText('Pain in the left ear after swimming')).toHaveCount(0);
});
