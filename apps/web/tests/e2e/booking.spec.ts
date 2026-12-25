import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

/** The first time that is still free, on the first day with free times. */
const pickTime = async (page: Page, at = 0) => { await page.getByRole('group', { name: 'Free times' }).getByRole('button').nth(at).click(); };

test('a patient books, tells about allergies, moves; the desk checks who it is', async ({ page, browser }) => {
    test.setTimeout(150_000);
    const centre = `Booking ${number().slice(4)}`;
    const owner = number();
    execFileSync('php', ['artisan', 'demo:centre', owner, centre]);

    await signIn(page, number());
    await page.getByLabel('First name').fill('Nomsa');
    await page.getByLabel('Last name').fill('Dlamini');
    await page.getByLabel('Birth date').fill('1984-06-09');
    await page.getByRole('button', { name: 'Save this person' }).click();
    await expect(done(page)).toContainText('Nomsa is added');
    await page.getByRole('button', { name: 'Book a visit' }).click();
    await page.getByLabel('Name or town').fill(centre);
    await page.getByRole('button', { name: 'Find' }).click();
    await expect(page.getByRole('button', { name: `Book at ${centre}` })).toBeVisible();
    await looksRight(page, 'my-places');
    await page.getByRole('button', { name: `Book at ${centre}` }).click();
    await page.getByRole('button', { name: /^Doctor visit/ }).click();
    // Tomorrow: moving stays possible at every hour of the day this test runs.
    await page.getByRole('button', { name: /, \d+ free$/ }).nth(2).click();
    await pickTime(page, 3);
    await page.getByRole('button', { name: 'Book this visit' }).click();
    await expect(page.getByText('Choose who pays.')).toBeVisible();
    await page.getByRole('button', { name: 'No ID now' }).click();
    await page.getByRole('button', { name: 'Female' }).click();
    await page.getByRole('button', { name: 'We pay ourselves' }).click();
    await page.getByRole('button', { name: 'Yes, send' }).click();
    await looksRight(page, 'my-book');
    await page.getByRole('button', { name: 'Book this visit' }).click();
    await expect(done(page)).toContainText('Your visit is booked');
    await page.getByLabel('Is there anything you must not get?').fill('Penicillin');
    await looksRight(page, 'my-visit-form');
    await page.getByRole('button', { name: 'Give this to the doctor' }).click();
    await expect(done(page)).toContainText('The doctor can read it now');
    await page.getByRole('button', { name: 'Move', exact: true }).click();
    // Not today or tomorrow: Nomsa has a visit there already, and the free times of today slide with the clock.
    await page.getByRole('button', { name: /, \d+ free$/ }).nth(3).click();
    await expect(page.getByRole('button', { name: /, \d+ free$/ }).nth(3)).toHaveAttribute('aria-pressed', 'true');
    await pickTime(page, 6);
    await page.getByRole('button', { name: 'Move my visit' }).click();
    await expect(done(page)).toContainText('Your visit is moved');
    await looksRight(page, 'my-visit');
    await page.getByRole('button', { name: 'All visits' }).click();
    await expect(page.getByRole('heading', { name: 'Coming up' })).toBeVisible();
    await looksRight(page, 'my-visits');

    const desk = await someone(browser);
    await signIn(desk, owner);
    await desk.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(desk);
    await desk.getByRole('button', { name: new RegExp(centre) }).click();
    await expect(desk.getByRole('heading', { name: 'My day' })).toBeVisible();
    await desk.goto('/centre/diary/online');
    await expect(desk.getByRole('heading', { name: 'Patients can book online' })).toBeVisible();
    await looksRight(desk, 'online-booking');
    await desk.goto('/centre/patients');
    await expect(desk.getByText('Check who this is').filter({ visible: true }).first()).toBeVisible();
    await desk.getByRole('button', { name: 'Open the file of Nomsa Dlamini' }).filter({ visible: true }).first().click();
    await expect(desk.getByRole('heading', { name: 'Who is this?' })).toBeVisible();
    await looksRight(desk, 'who-is-this');
    await desk.getByRole('button', { name: 'Same person as file 5' }).click();
    await desk.getByRole('button', { name: 'Yes, one file' }).click();
    await expect(done(desk)).toContainText('Both files are one now');
    await desk.getByRole('button', { name: 'Show in the app of the patient' }).click();
    const code = await desk.getByTestId('app-code').innerText();
    await looksRight(desk, 'app-code');
    await desk.getByRole('button', { name: /^Open the visit of Nomsa/ }).filter({ hasText: 'Booked online' }).click();
    await expect(desk.getByText('Penicillin')).toBeVisible();
    await looksRight(desk, 'visit-with-form');

    await page.getByRole('button', { name: 'I have a code from my centre' }).click();
    await page.getByLabel('Code', { exact: true }).fill(code);
    await page.getByRole('button', { name: 'Connect the file' }).click();
    await expect(done(page)).toContainText(`${centre} is connected`);
    await expect(page.getByRole('button', { name: /^Open the visit of Nomsa/ })).toHaveCount(3);
});
