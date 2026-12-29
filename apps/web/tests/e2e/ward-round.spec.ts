import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('a ward calls, the doctor comes, orders from a set, and signs the note of the round', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, doctor] = [number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--beds=', `--round=${doctor}`);
    // The doctor of the ward.
    await come(page, doctor, centre);
    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Round and calls' }).click();
    await expect(page.getByRole('heading', { name: '2 calls wait for you' })).toBeVisible();
    await looksRight(page, 'round-board');
    await page.getByRole('button', { name: /^I come to/ }).first().click();
    await expect(done(page)).toContainText('The ward knows that you come');
    await expect(page.getByRole('heading', { name: 'A ward waits for you' })).toBeVisible();

    await page.getByRole('button', { name: 'Go on with the round' }).click();
    await expect(page.getByText('Not seen today')).toBeVisible();
    await page.getByRole('button', { name: 'Order', exact: true }).click();
    await page.getByRole('button', { name: 'Made-up example: first day on the ward' }).click();
    await page.getByRole('button', { name: 'Order with my name' }).click();
    await expect(page.getByText('Tick at least one line, or write a task.')).toBeVisible();
    await page.getByRole('checkbox', { name: /^Weigh the patient/ }).click();
    await page.getByRole('button', { name: 'Write a task' }).click();
    await page.locator('#own-0').fill('Give 5 mg now');
    await looksRight(page, 'round-order');
    await page.getByRole('button', { name: 'Order with my name' }).click();
    await expect(page.getByRole('alert').first()).toContainText('looks like a medicine');
    await page.locator('#own-0').fill('Walk with her to the window');
    await page.getByRole('button', { name: 'Order with my name' }).click();
    await expect(done(page)).toContainText('Ordered');
    await page.getByRole('button', { name: 'Done: Walk with her to the window' }).click();
    await expect(done(page)).toContainText('Done');
    await looksRight(page, 'round-stay');

    await page.getByRole('button', { name: 'Speak or write the note' }).click();
    await expect(page).toHaveURL(/story\?listen=1/);
    await page.getByLabel(/^What I found/).fill('Slept well, walks to the window');
    await page.locator('button[form="the-note"]').click();
    await expect(done(page)).toContainText('Signed');
    await expect(page.getByRole('button', { name: 'File of the patient' })).toHaveCount(0);
    await page.getByRole('button', { name: 'The round', exact: true }).click();
    await expect(page.getByText(/^Seen today,/)).toBeVisible();
    await expect(page.getByRole('button', { name: /^Next: / })).toBeVisible();

    // The owner writes the times, and calls from the page of a patient.
    const desk = await someone(browser);
    await come(desk, owner, centre);
    await desk.goto('/centre/beds/round');
    await desk.getByRole('button', { name: 'Change the times' }).click();
    await desk.getByLabel(/^Now/).fill('90');
    await desk.getByLabel('Who decided it?').fill('Dr Example, clinical lead');
    await desk.getByRole('button', { name: 'Save the times' }).click();
    await expect(desk.getByText('What is needed now cannot take longer', { exact: false })).toBeVisible();
    await desk.getByLabel(/^Now/).fill('5');
    await desk.getByRole('button', { name: 'Save the times' }).click();
    await expect(done(desk)).toContainText('Saved');
    await desk.getByRole('button', { name: /^Open the round of/ }).last().click();
    await desk.getByRole('button', { name: 'Call a doctor' }).click();
    await desk.getByRole('button', { name: /^Now: / }).click();
    await desk.getByRole('button', { name: /^Dr Lindiwe Khumalo/ }).click();
    await desk.getByRole('button', { name: 'Call now' }).click();
    await expect(desk.getByText('Write what happened.')).toBeVisible();
    await desk.getByLabel(/^What happened\?/).fill('He is very pale since ten minutes');
    await desk.getByLabel(/^What do you need\?/).fill('Come and look');
    await looksRight(desk, 'round-call');
    await desk.getByRole('button', { name: 'Call now' }).click();
    await expect(done(desk)).toContainText('The doctor is called');
    // It comes to the doctor by itself.
    await page.goto('/centre/beds/round');
    await expect(page.getByText('He is very pale since ten minutes')).toBeVisible();
    await page.getByRole('button', { name: /^Answer about/ }).first().click();
    await page.getByRole('button', { name: 'Send the answer' }).click();
    await expect(page.getByText('Write what the ward has to do.')).toBeVisible();
    await page.getByLabel(/^What has the ward to do\?/).fill('Let him lie down, I am on the stairs');
    await page.getByRole('button', { name: 'Send the answer' }).click();
    await expect(done(page)).toContainText('The ward has your answer');
});

test('a set of orders needs a second doctor', async ({ page }) => {
    test.setTimeout(150_000);
    const [owner, doctor] = [number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--beds=', `--round=${doctor}`);
    await come(page, doctor, centre);
    await page.goto('/centre/beds/sets');
    await expect(page.getByRole('heading', { name: '2 of 3 can be used' })).toBeVisible();
    await looksRight(page, 'round-sets');
    await page.getByRole('button', { name: /^Sign Made-up/ }).click();
    await expect(page.getByText('Read every line, then tick the box.')).toBeVisible();
    await page.getByRole('checkbox', { name: 'I have read every line, and I agree' }).click();
    await page.getByRole('button', { name: /^Sign Made-up/ }).click();
    await expect(done(page)).toContainText('Signed');
    // The new version takes the place of the old one.
    await expect(page.getByRole('heading', { name: '2 of 2 can be used' })).toBeVisible();
    await page.getByRole('button', { name: 'Write a set' }).click();
    await page.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(page.getByText('Give the set a name, 3 to 120 letters.')).toBeVisible();
    await page.getByLabel(/^Name of the set/).fill('Second day');
    await page.getByLabel('Words', { exact: true }).fill('Ask how the night was');
    await page.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(done(page)).toContainText('Saved');
    await expect(page.getByText('You wrote it. Another doctor has to read and sign it.')).toBeVisible();
});
