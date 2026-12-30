import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

async function itIsMe(page: Page, phone: string) {
    const day = artisan('tinker', '--execute', `echo App\\Identity\\Account::forPhone(App\\Identity\\Phone::from('${phone}'))->people()->where('relation', 'self')->sole()->birth_date;`).toString().trim();
    await page.getByLabel('Your birth date').fill(day.slice(0, 10));
    await page.getByRole('button', { name: 'Open', exact: true }).click();
}

test('one page for the whole stay: what to do now, every question with its answer, and the hospital sees where people stop', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, comes, here] = [number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--scripts', '--beds=', `--coming=${comes}`, '--round=', '--nurse=', `--day=${here}`, `--says=${comes}`, '--hospital-app');

    // Before the hospital: one button on the first page, one thing to do on top.
    await signIn(page, comes);
    await itIsMe(page, comes);
    await page.getByRole('button', { name: 'My hospital: one thing is open' }).click();
    await expect(page.getByRole('heading', { name: 'Before the hospital' })).toBeVisible();
    await expect(page.getByText('One thing is still open.')).toBeVisible();
    await expect(page.getByTestId('ask').filter({ hasText: 'the picture was there' })).toContainText('Answered');
    await looksRight(page, 'way-before');
    await page.getByRole('button', { name: 'Prepare at home', exact: true }).click();
    await expect(page).toHaveURL(/\/me\/stay$/);

    // In the hospital: the bell comes first, and a question stands on this page at once.
    const other = await someone(browser);
    await signIn(other, here);
    await itIsMe(other, here);
    await other.getByRole('button', { name: 'My hospital: my day' }).click();
    await expect(other.getByText('press the bell at your bed')).toBeVisible();
    await other.getByRole('button', { name: 'My day in hospital', exact: true }).click();
    await other.getByLabel('Your question').fill('When may I go home?');
    await other.getByRole('button', { name: 'Ask the doctor' }).click();
    await expect(done(other)).toContainText('Your question is there');
    await other.goto('/me/stay/all');
    await expect(other.getByTestId('ask').filter({ hasText: 'When may I go home?' })).toContainText('Waits for an answer');
    await looksRight(other, 'way-inside');

    // The hospital sees sums, and no words of anybody.
    const lead = await someone(browser);
    await signIn(lead, owner);
    await lead.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(lead);
    await lead.getByRole('button', { name: new RegExp(centre) }).click();
    await lead.goto('/centre/beds');
    await lead.getByRole('button', { name: 'How patients manage' }).click();
    await expect(lead.getByRole('heading', { name: 'Most stop at: tick what is in the bag' })).toBeVisible();
    await expect(lead.getByText('When may I go home?')).toHaveCount(0);
    await looksRight(lead, 'way-centre');
    await lead.getByRole('button', { name: 'Steps done, of 100: show table' }).click();
    await expect(lead.getByRole('columnheader', { name: 'Week from' })).toBeVisible();
});

test('HQ sees where patients of all hospitals stop, and writes down what is better', async ({ page }) => {
    test.setTimeout(150_000);
    const phone = number();
    artisan('hq:add', phone, 'Lindiwe Maseko', 'hq-super-admin');
    artisan('demo:hospital-app');
    await signIn(page, phone);
    await page.getByRole('button', { name: /HQ/ }).first().click();
    await setUpSecondStep(page);
    await page.goto('/hq');
    await menu(page, 'Hospital app');
    await expect(page.getByRole('heading', { name: 'Most stop at: tick what is in the bag' })).toBeVisible();
    await expect(page.getByText('In 1 week something is left out')).toBeVisible();
    const more = page.getByRole('button', { name: /^Show all \d+$/ });
    if (await more.count()) await more.click();
    await expect(page.getByTestId('change').filter({ hasText: 'bigger boxes' }).first()).toContainText('does not prove');
    await looksRight(page, 'way-hq');
    await page.getByRole('button', { name: 'Write down what is better' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Choose the part.')).toBeVisible();
    await page.getByLabel('Which part?').selectOption({ label: 'Read about the operation' });
    const words = `Shorter words, tried by ${phone.slice(5)}`;
    await page.getByLabel('What is better now?').fill(words);
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await expect(page.getByTestId('change').filter({ hasText: words })).toContainText('Too early');
});
