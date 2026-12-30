import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

async function come(page: Page, phone: string, place: string) {
    await signIn(page, phone);
    const door = page.getByRole('button', { name: new RegExp(place) });
    await door.click();
    await setUpSecondStep(page);
    await door.click();
}

test('care first: nobody asks for money in an emergency, then the team writes what was done, and the desk makes one bill', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, nurse, clerk] = [number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--first-hour=${nurse}`, `--after-care=${clerk}`]);

    // The desk. The newest patient is in theatre: no money.
    await come(page, clerk, centre);
    await menu(page, 'After care');
    await expect(page.getByRole('heading', { name: /day(s have| has) come/ })).toBeVisible();
    await looksRight(page, 'after-board');
    await page.getByRole('button', { name: /^Has to wait/ }).click();
    await page.getByRole('button', { name: /^Open number 26/ }).filter({ visible: true }).click();
    await expect(page.getByText('Please do not ask the patient or the family for money')).toBeVisible();
    await looksRight(page, 'after-care-first');
    const waits = page.url();
    await page.getByRole('button', { name: 'File of the patient' }).click();
    await page.waitForURL(/\/centre\/patients\//);
    const file = page.url();
    await page.goto(`${file}/bill`);
    await expect(page.getByText('Care comes first: ask for no money', { exact: false })).toBeVisible();

    // A nurse writes that it is over, and what was done.
    const team = await someone(browser);
    await come(team, nurse, centre);
    await team.goto('/centre/after-care');
    await expect(team.getByRole('heading', { name: /for your words/ })).toBeVisible();
    await team.goto(waits);
    await team.getByRole('button', { name: 'Yes, the emergency is over' }).click();
    await expect(done(team)).toContainText('Written');
    await team.getByRole('button', { name: 'Save what was done' }).click();
    await expect(team.getByText('Was it an emergency? Choose yes or no.')).toBeVisible();
    await team.getByLabel('Find a service').fill('dress');
    await team.getByRole('button', { name: 'Add Wound dressing' }).click();
    await team.getByLabel('Find a service').fill('doctor visit');
    await team.getByRole('button', { name: 'Add Doctor visit', exact: true }).click();
    await team.getByRole('button', { name: 'Yes', exact: true }).click();
    await looksRight(team, 'after-services');
    await team.getByRole('button', { name: 'Save what was done' }).click();
    await expect(done(team)).toContainText('The desk sees the services');

    // Back at the desk: who pays, and one bill.
    await page.goto(waits);
    await expect(page.getByText('Help to remember')).toBeHidden();
    await page.getByRole('button', { name: /^The patient/ }).click();
    await looksRight(page, 'after-payer');
    await page.getByRole('button', { name: 'Save who pays' }).click();
    await expect(done(page)).toContainText('Saved');
    await page.getByRole('button', { name: 'Make the bill' }).click();
    await expect(page.getByText('What the care team wrote down is filled in', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: 'Make the bill' }).click();
    await expect(done(page)).toContainText('is ready');
    await page.goto(waits);
    await page.getByRole('button', { name: 'Tell the patient kindly' }).click();
    await expect(done(page)).toContainText('The message is on its way');
    await looksRight(page, 'after-billed');
    await page.getByRole('button', { name: 'Paper with the times' }).click();
    await expect(page.getByText('it was an emergency', { exact: false })).toBeVisible();
    await looksRight(page, 'after-paper');

    // Somebody outside pays, and a day has come.
    await page.goto('/centre/after-care');
    await page.getByRole('button', { name: /^Has to wait/ }).click();
    await page.getByRole('row').or(page.getByRole('listitem')).filter({ hasText: 'Look again, since' }).getByRole('button', { name: /^Open/ }).filter({ visible: true }).first().click();
    await expect(page.getByRole('heading', { name: /^What did they say/ })).toBeVisible();
    await looksRight(page, 'after-outside');

    // Nobody knows the name yet.
    await page.goto('/centre/after-care');
    await page.getByRole('button', { name: /^Open number 25, Unknown/ }).filter({ visible: true }).click();
    await expect(page.getByRole('heading', { name: 'Somebody knows the name now?' })).toBeVisible();
    await page.getByRole('button', { name: 'Ask not to charge' }).click();
    await page.getByLabel('Why? No illness, please').fill('Nobody came for him, and nobody can pay');
    await page.getByRole('button', { name: 'Ask for it' }).click();
    await expect(done(page)).toContainText('It waits for a yes');
    await expect(page.getByText('You asked for it. Somebody else has to say yes.')).toBeVisible();
    await looksRight(page, 'after-unknown');
});
