import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

test('a waiting room: television, walk-in, urgent first, call, not there, done', async ({ page, browser }) => {
    test.setTimeout(150_000);
    const centre = `Queue ${number().slice(4)}`;
    const owner = number();
    execFileSync('php', ['artisan', 'demo:centre', owner, centre]);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Queue');
    await expect(page.getByRole('heading', { name: 'Next: 2, Ayesha Patel' })).toBeVisible();

    const tv = await someone(browser);
    await tv.goto('/screen');
    const code = await tv.getByTestId('screen-code').innerText();
    await looksRight(tv, 'screen-connect');
    await page.getByLabel('Letters on the screen').fill(code);
    await page.getByRole('button', { name: 'Connect the screen' }).click();
    await expect(done(page)).toContainText('The screen is connected');
    await expect(tv.getByRole('heading', { name: centre })).toBeVisible({ timeout: 10_000 });

    // Somebody comes without an appointment and cannot wait.
    await page.goto('/centre/patients?new=1');
    await page.getByRole('button', { name: 'No ID now' }).click();
    await page.getByLabel('First name').fill('Zanele');
    await page.getByLabel('Last name').fill('Mthembu');
    await page.getByLabel('Birth date').fill('2023-02-11');
    await page.getByRole('button', { name: 'Female' }).click();
    await page.getByRole('button', { name: /^The patient/ }).click();
    await page.getByRole('button', { name: 'Register', exact: true }).click();
    await expect(done(page)).toContainText('Zanele Mthembu is registered');
    await page.getByRole('button', { name: 'Is here now' }).click();
    await page.getByRole('button', { name: /^Help now/ }).click();
    await page.getByRole('button', { name: 'Give a number' }).click();
    await expect(page.getByText('Type in a few words why this person cannot wait.')).toBeVisible();
    await page.getByLabel('Why?').fill('Small child, high fever');
    await looksRight(page, 'walk-in');
    await page.getByRole('button', { name: 'Give a number' }).click();
    await expect(done(page)).toContainText('Number 3');
    await expect(page.getByText('Zanele Mthembu (3) needs help now.')).toBeVisible();
    await looksRight(page, 'queue');

    // Room 1 is in use by the demo patient, so Room 2 is offered.
    await expect(page.getByLabel('Into')).toHaveValue(/.+/);
    await page.getByRole('button', { name: 'Call number 3', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Visit of Zanele Mthembu is done' })).toBeVisible();
    await expect(tv.getByText('Room 2')).toBeVisible({ timeout: 10_000 });
    await expect(tv.getByText('Zanele')).toHaveCount(0);
    await looksRight(tv, 'screen');
    await page.getByRole('button', { name: 'Number 3 is not there' }).click();
    await expect(done(page)).toContainText('Back in the queue');
    await expect(page.getByText('Was not there once')).toBeVisible();
    await page.getByRole('button', { name: 'Urgent: Ayesha Patel' }).click();
    await page.getByRole('button', { name: /^Soon/ }).click();
    await page.getByLabel('Why?').fill('Pain');
    await page.getByRole('button', { name: 'Change the queue' }).click();
    await expect(done(page)).toContainText('The queue is changed');
    await page.getByRole('button', { name: 'Call number 3', exact: true }).click();
    await page.getByRole('button', { name: 'Visit of Zanele Mthembu is done' }).click();
    await expect(page.getByRole('heading', { name: 'Next: 2, Ayesha Patel' })).toBeVisible();
    await looksRight(page, 'queue-after');
    await page.getByRole('button', { name: 'Take off the screen Waiting room' }).click();
    await expect(tv.getByRole('heading', { name: 'Connect this screen' })).toBeVisible({ timeout: 10_000 });
});
