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

test('a patient asks for water, chooses lunch and asks a question; ward, doctor and kitchen see it', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, doctor, nurse, patient] = [number(), number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--beds=', `--round=${doctor}`, `--nurse=${nurse}`, `--day=${patient}`);
    await signIn(page, patient);
    const born = page.getByLabel('Your birth date');
    const day = execFileSync('php', ['artisan', 'tinker', '--execute', `echo App\\Identity\\Account::forPhone(App\\Identity\\Phone::from('${patient}'))->people()->sole()->birth_date;`]).toString().trim();
    await born.fill(day.slice(0, 10));
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await page.getByRole('button', { name: 'My day in hospital' }).click();
    await expect(page.getByText('This is not the bell.')).toBeVisible();
    await looksRight(page, 'day-mine');

    // Pain: the page says "press the bell" before anything else.
    await page.getByRole('button', { name: 'I have pain' }).click();
    await expect(page.getByText('Press the bell now.')).toBeVisible();
    await page.getByRole('button', { name: 'Back', exact: true }).click();
    await page.getByRole('button', { name: 'Water', exact: true }).click();
    await page.getByLabel(/^Do you want to say more/).fill('With ice, please');
    await page.getByRole('button', { name: 'Tell the ward' }).click();
    await expect(done(page)).toContainText('The ward sees it now');

    // A dish with a word of the allergies cannot be chosen on the phone.
    await page.getByRole('button', { name: 'Choose: Breakfast, Tomorrow' }).or(page.getByRole('button', { name: 'Choose: Lunch, Tomorrow' })).first().click();
    const egg = page.getByRole('button', { name: /^Bread and egg/ });
    if (await egg.count()) await expect(egg).toBeDisabled();
    await page.getByRole('button', { name: /^(Porridge|Pumpkin soup)/ }).click();
    await expect(done(page)).toContainText('Your choice is written down');
    await page.getByRole('button', { name: 'Ask the doctor' }).click();
    await expect(page.getByText('Write your question, 3 to 400 letters.')).toBeVisible();
    await page.getByLabel(/^Your question/).fill('Can my children visit on Sunday?');
    await page.getByRole('button', { name: 'Ask the doctor' }).click();
    await expect(done(page)).toContainText('Your question is there');

    const ward = await someone(browser);
    await come(ward, nurse, centre);
    await ward.goto('/centre/beds');
    await ward.getByRole('button', { name: 'Wishes and questions' }).click();
    await expect(ward.getByRole('heading', { name: 'One patient has pain or feels worse' })).toBeVisible();
    await looksRight(ward, 'day-ward');
    await ward.getByRole('button', { name: /^I come: Water/ }).first().click();
    await expect(done(ward)).toContainText('The patient knows that you come');
    await ward.getByRole('button', { name: /^Open the day of/ }).first().click();
    await ward.getByRole('button', { name: 'Write', exact: true }).click();
    await ward.getByLabel(/^In words for the patient/).fill('Your bed gets clean sheets');
    await ward.getByRole('button', { name: 'Show it to the patient' }).click();
    await expect(ward.getByText('Read it once more, then tick the box.')).toBeVisible();
    await ward.getByRole('checkbox').click();
    await ward.getByRole('button', { name: 'Show it to the patient' }).click();
    await expect(done(ward)).toContainText('The patient sees it now');
    await ward.getByRole('button', { name: 'Change what is allowed' }).click();
    await ward.getByRole('button', { name: 'No, nothing by mouth' }).click();
    await ward.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(ward)).toContainText('Written down');
    await expect(ward.getByText('Nothing by mouth').first()).toBeVisible();
    await looksRight(ward, 'day-stay');

    // The doctor answers on the round, the patient reads it.
    const round = await someone(browser);
    await come(round, doctor, centre);
    await round.goto('/centre/beds/day');
    await round.getByRole('button', { name: 'Everybody', exact: false }).click();
    await round.getByRole('button', { name: /^Open the day of Maria/ }).click();
    await round.getByRole('button', { name: /^Answer: Can my children/ }).click();
    await round.getByRole('button', { name: 'Send the answer' }).click();
    await expect(round.getByText('Write a short answer, or say that you talked about it.')).toBeVisible();
    await round.getByLabel(/^Your answer/).fill('Yes, two at a time');
    await round.getByRole('button', { name: 'Send the answer' }).click();
    await expect(done(round)).toContainText('Answered');
    await page.goto('/me/stay/day');
    await expect(page.getByText('Yes, two at a time')).toBeVisible();
});

test('the kitchen reads who eats what, and writes the menu', async ({ page }) => {
    test.setTimeout(150_000);
    const owner = number();
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--beds=', '--round=', '--nurse=', '--day=');
    await come(page, owner, centre);
    await page.goto('/centre/beds/kitchen');
    await page.getByRole('button', { name: 'Tomorrow' }).click();
    await page.getByRole('button', { name: /^Lunch/ }).click();
    await expect(page.getByRole('heading', { name: 'Lunch, tomorrow at 12:30' })).toBeVisible();
    await expect(page.getByText('NOTHING TO EAT OR DRINK', { exact: true })).toBeVisible();
    await expect(page.getByText('Nobody wrote anything down').first()).toBeVisible();
    await looksRight(page, 'day-kitchen');
    await page.getByRole('button', { name: 'Change the menu' }).click();
    await page.getByRole('button', { name: 'New dish' }).click();
    await page.getByLabel('Name of the dish').fill('Fruit salad');
    await page.getByRole('button', { name: 'Save the dish' }).click();
    await expect(page.getByText('Write what is in it, also nuts, milk, eggs, fish and wheat.')).toBeVisible();
    await expect(page.getByText('Choose at least one meal.')).toBeVisible();
    await looksRight(page, 'day-menu');
    await page.getByLabel(/^What is in it/).fill('Apple, orange, banana');
    await page.getByRole('button', { name: 'Supper', exact: true }).click();
    await page.getByRole('button', { name: 'Save the dish' }).click();
    await expect(done(page)).toContainText('Saved');
    await expect(page.getByRole('heading', { name: '6 dishes at 3 meals' })).toBeVisible();
});
