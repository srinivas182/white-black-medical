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

test('the pharmacy fills a cupboard, a nurse receives and takes for a patient, and the office says what it costs', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, pharmacist, nurse] = [number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--scripts', '--beds=', '--coming=', '--round=', '--nurse=', `--medicines=${pharmacist}`, '--cases=', '--shelf', `--cupboards=${nurse}`);

    // The nurse: what came is counted, and the line of a colleague gets the second name.
    await come(page, nurse, centre);
    await page.goto('/centre/beds/cupboards');
    await expect(page.getByRole('heading', { name: '2 things wait for you' })).toBeVisible();
    await looksRight(page, 'cup-board');
    await page.getByRole('textbox', { name: /^Counted/ }).fill('20');
    await page.getByRole('button', { name: 'Receive Exampril' }).click();
    await expect(page.getByText('Count once more. If it is less, write what you see.')).toBeVisible();
    await page.getByRole('textbox', { name: /^Counted/ }).fill('26');
    await page.getByRole('button', { name: 'Receive Exampril' }).click();
    await expect(done(page)).toContainText('Received');
    await page.getByRole('button', { name: /^I have seen it too: Invental/ }).click();
    await expect(done(page)).toContainText('Your name stands there too');

    // Taking: choose the patient, tap, ready.
    await page.getByRole('button', { name: 'Open Ward A, trolley' }).click();
    await looksRight(page, 'cup-one');
    await page.getByRole('button', { name: 'Take for a patient' }).click();
    await page.getByRole('button', { name: /^Maria van Zyl/ }).click();
    const more = page.getByRole('button', { name: 'One more: Wound bandage 10 cm, W310' });
    await more.click();
    await more.click();
    await page.getByRole('button', { name: /^One more: Syringe/ }).click();
    await looksRight(page, 'cup-take');
    await page.getByRole('button', { name: 'Write down for Maria van Zyl' }).click();
    await expect(done(page)).toContainText('The cupboard has counted down');

    // What has ended goes back.
    await page.getByRole('button', { name: /^Send back or throw away: Demozol syrup/ }).click();
    await page.getByRole('button', { name: 'Send it back' }).click();
    await expect(done(page)).toContainText('It is on the way back');

    // Counting, without the number of the book.
    await page.getByRole('button', { name: 'Count', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'What lies here' })).toBeHidden();
    await page.getByLabel(/^Gloves/).fill('1');
    await looksRight(page, 'cup-count');
    await page.getByRole('button', { name: 'I have counted' }).click();
    await expect(page.getByText(/^In the book there are/)).toBeVisible();
    await page.getByLabel('Why is it different?').fill('A box was given to Ward B');
    await page.getByRole('button', { name: 'I have counted' }).click();
    await expect(done(page)).toContainText('One line did not fit');

    // The locked one keeps every line.
    await page.getByRole('button', { name: 'All cupboards' }).click();
    await page.getByRole('button', { name: 'Open Ward A, safe' }).click();
    await expect(page.getByRole('heading', { name: 'Every line, with what was left' })).toBeVisible();
    await looksRight(page, 'cup-safe');

    // The pharmacy looks for what did not arrive, and fills up.
    const shelf = await someone(browser);
    await come(shelf, pharmacist, centre);
    await shelf.goto('/centre/beds/cupboards');
    await expect(shelf.getByText('6 of 30 pieces did not arrive.')).toBeVisible();
    await looksRight(shelf, 'cup-pharmacy');
    await shelf.getByRole('button', { name: /^Found: Gloves/ }).click();
    await shelf.getByLabel('Where was it?').fill('In the second bag');
    await shelf.getByRole('button', { name: 'Put it back on the shelf' }).click();
    await expect(done(shelf)).toContainText('Found');
    await shelf.getByRole('button', { name: 'Open Ward A, trolley' }).click();
    await shelf.getByRole('button', { name: 'Fill it up' }).click();
    await looksRight(shelf, 'cup-send');
    await shelf.getByRole('button', { name: /^Send \d+ things?$/ }).click();
    await expect(done(shelf)).toContainText('It is on the way');

    // The office: one word for each thing, and every stay has its sum.
    const office = await someone(browser);
    await come(office, owner, centre);
    await office.goto('/centre/beds/cupboards/prices');
    await expect(office.getByText('Say it once.')).toBeVisible();
    await looksRight(office, 'cup-prices');
    await office.getByLabel('Which price is it? Syringe 5 ml').selectOption({ label: 'Syringe, one piece' });
    await office.getByRole('button', { name: /^Save the price of Syringe/ }).click();
    await expect(done(office)).toContainText('Saved');
    await office.getByRole('button', { name: 'Open Maria van Zyl' }).first().click();
    await expect(office.getByRole('heading', { name: 'What it costs' })).toBeVisible();
    await expect(office.getByText('2 × Wound bandage 10 cm').first()).toBeVisible();
    await looksRight(office, 'cup-stay');
});
