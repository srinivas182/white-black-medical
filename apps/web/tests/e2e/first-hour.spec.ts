import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

async function come(page: Page, phone: string, place: string) {
    await signIn(page, phone);
    const door = page.getByRole('button', { name: new RegExp(place) });
    await door.click();
    await setUpSecondStep(page);
    await door.click();
}

test('the first hour: a crew hands over, a set opens, the card is read with a reason, and a doctor takes over', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, nurse, doctor, patient] = [number(), number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--trips=', `--card=${patient}`, `--first-hour=${nurse}`, `--first-hour-doctor=${doctor}`]);

    await come(page, nurse, centre);
    await page.goto('/centre/first-hour');
    await expect(page.getByRole('heading', { name: 'One patient: something is late' })).toBeVisible();
    await looksRight(page, 'hour-board');

    // Somebody without a name: two answers start the clock.
    await page.getByRole('button', { name: 'Somebody has come' }).click();
    await page.getByRole('button', { name: 'Start the clock' }).click();
    await expect(page.getByText('Write in a few words why the person came.')).toBeVisible();
    await page.getByLabel(/^Why does the person come/).fill('Made-up example: found in the street, does not answer');
    await page.getByRole('button', { name: 'By car' }).click();
    await looksRight(page, 'hour-come');
    await page.getByRole('button', { name: 'Start the clock' }).click();
    await expect(done(page)).toContainText('The clock runs');
    await expect(page.getByRole('heading', { name: 'Unknown person' })).toBeVisible();
    await page.getByRole('button', { name: 'The person cannot answer' }).click();
    await page.getByLabel(/^The 12 numbers of the card/).fill('1000 2000 3000');
    await page.getByRole('button', { name: 'Open the card' }).click();
    await expect(page.getByText('Write why you need it now, at least 5 letters. The patient reads it.')).toBeVisible();
    await page.getByLabel(/^Why now, in your words/).fill('Does not answer, and we have to know what is not allowed');
    await page.getByRole('button', { name: 'Open the card' }).click();
    await expect(done(page)).toContainText('The card is open');
    await page.getByRole('button', { name: 'Tell the team what the person must not get' }).click();
    await expect(done(page)).toContainText('It stands on top now');
    await looksRight(page, 'hour-card');

    // The crew of the house stands at the door.
    const unknown = page.url();
    await page.goto('/centre/first-hour');
    await page.getByRole('button', { name: /^Is here: Unknown man or boy/ }).click();
    await expect(done(page)).toContainText('The clock runs');
    await expect(page.getByRole('heading', { name: 'Ayanda Molefe still has the patient' })).toBeVisible();
    await looksRight(page, 'hour-crew');
    await page.getByRole('button', { name: 'I have read it, and I take over' }).click();
    await expect(done(page)).toContainText('You have taken over');
    await page.getByRole('button', { name: 'Open the set Example: a fall or an accident' }).click();
    await expect(done(page)).toContainText('The set is open');
    await page.getByRole('button', { name: /^Measure: All numbers/ }).click();
    await page.getByRole('textbox', { name: /^Pulse/ }).fill('95');
    await page.getByRole('button', { name: 'Save the numbers' }).click();
    await expect(done(page)).toContainText('The numbers stand in the list');
    await page.getByRole('button', { name: 'Done: Keep warm' }).click();
    await expect(page.getByRole('list', { name: 'Finished lines' }).getByText('Keep warm')).toBeVisible();
    await looksRight(page, 'hour-one');

    // Over to a doctor, in the order of the hospital.
    await page.getByRole('button', { name: 'Hand over' }).click();
    await page.getByLabel(/^Who and why/).fill('Unknown man, about 60, fell off a ladder');
    await page.getByLabel(/^What happened until now/).fill('Came with our crew, one set is open');
    await page.getByLabel(/^How the person is now/).fill('Awake, talks, pulse 95');
    await page.getByLabel(/^What waits/).fill('Pictures of the left hip');
    await page.getByRole('button', { name: 'To another place' }).click();
    await page.getByLabel(/^To which place/).fill('Theatre 2');
    await page.getByRole('button', { name: 'Ask a colleague to take over' }).click();
    await expect(page.getByText('Fill this in. If nobody knows it, write that.')).toBeVisible();
    await page.getByLabel(/^What was given/).fill('Oxygen by the crew');
    await looksRight(page, 'hour-write');
    await page.getByRole('button', { name: 'Ask a colleague to take over' }).click();
    await expect(done(page)).toContainText('It waits for a colleague');
    await expect(page.getByRole('button', { name: 'I have read it, and I take over' })).toBeHidden();

    const doc = await someone(browser);
    await come(doc, doctor, centre);
    await doc.goto(unknown);
    await expect(doc.getByRole('region', { name: 'Must not get' })).toContainText('Penicillin, swollen face');
    await expect(doc.getByRole('heading', { name: /^Card of/ })).toBeHidden();
    await doc.goto(page.url());
    await expect(doc.getByText('Goes to Theatre 2')).toBeVisible();
    await looksRight(doc, 'hour-take');
    await doc.getByRole('button', { name: 'I have read it, and I take over' }).click();
    await expect(done(doc)).toContainText('You have taken over');
    await expect(doc.getByText('This page can only be read.', { exact: false }).last()).toBeVisible();
    await looksRight(doc, 'hour-over');

    await doc.goto('/centre/first-hour/forms');
    await expect(doc.getByText('You wrote it. Another doctor has to read and sign it.')).toBeVisible();
    await looksRight(doc, 'hour-forms');
    await doc.getByRole('button', { name: 'Write a set' }).click();
    await looksRight(doc, 'hour-form');
});
