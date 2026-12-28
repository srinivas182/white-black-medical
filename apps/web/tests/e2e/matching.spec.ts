import { execFileSync } from 'node:child_process';
import { writeFileSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name }).click();
async function inside(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await expect(page.getByRole('navigation').first()).toBeVisible();
}

test('payments of medical aids find their bills, short ones get a decision, and a patient pays in parts', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, clerk, mother] = [number(), number(), number()];
    const centre = `Match ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--claims=${clerk}`, '--link', '--answers', `--money=${mother}`, '--matching'], { timeout: 120_000 });
    await inside(page, owner, centre);
    await page.goto('/centre/matching');
    await expect(page.getByRole('heading', { name: /claims need one tap$/ })).toBeVisible();
    await looksRight(page, 'matching-board');

    // One claim with a number that nobody knows, and money that was taken back.
    await page.getByRole('button', { name: /^Demo Scheme Blue.*PAY 5190/ }).click();
    await expect(page.getByText('We have no bill with this number.')).toBeVisible();
    await looksRight(page, 'matching-one');
    const back = page.getByTestId('line').filter({ hasText: 'They took money back' });
    await back.getByRole('button', { name: /^Yes, line/ }).click();
    await expect(done(page)).toContainText('It is on bill');
    const lost = page.getByTestId('line').filter({ hasText: 'We have no bill with this number.' });
    await lost.getByRole('button', { name: /^Put aside/ }).click();
    await lost.getByLabel(/^Why\?/).fill('We ask the medical aid');
    await lost.getByRole('button', { name: 'Put it aside', exact: true }).click();
    await expect(done(page)).toContainText('Put aside');
    await expect(page.getByText('1 put aside').first()).toBeVisible();

    // A list with columns that nobody has seen.
    await page.goto('/centre/matching');
    await press(page, 'Read a list');
    const file = test.info().outputPath('fund.csv');
    writeFileSync(file, 'Ref A,Bedrag,Betaal\n99123,10.00,10.00\n');
    await page.getByLabel('Which medical aid paid?').fill('Demo Scheme White');
    await page.getByLabel(/^Their list of the payment/).setInputFiles(file);
    await press(page, 'Read the list');
    await expect(page.getByText(/^This list is new to us/)).toBeVisible();
    await looksRight(page, 'matching-columns');
    await page.getByLabel('Your bill number').selectOption({ index: 1 });
    await page.getByLabel('What they paid').selectOption({ index: 3 });
    await press(page, 'Read the list');
    await expect(page.getByText('This file does not say when they paid. Choose the day.')).toBeVisible();
    await page.getByLabel('When did they pay?').fill(new Date(Date.now() - 2 * 86_400_000).toISOString().slice(0, 10));
    await press(page, 'Read the list');
    await expect(done(page)).toContainText('One claim is read');
    await expect(page.getByText(/^No line of the bank has this amount/)).toBeVisible();

    // The money of the other payment comes with the next file of the bank.
    await page.goto('/centre/matching');
    const waits = page.getByRole('button', { name: /^Demo Scheme Green.*Not seen at the bank yet/ });
    const cents = (await waits.locator('b.num').innerText()).replace(/[^\d.,]/g, '').replace(/,/g, '');
    const day = new Date(Date.now() - 86_400_000).toISOString().slice(0, 10);
    const bank = test.info().outputPath('bank.csv');
    writeFileSync(bank, `Account Number,62000004417\nDate,Description,Amount\n${day},DEMO SCHEME GREEN PAY 7702,${cents}\n`);
    await page.goto('/centre/finance/bank');
    await press(page, 'Read a file');
    await page.getByLabel(/^File of your bank/).setInputFiles(bank);
    await press(page, 'Read the file');
    await expect(done(page)).toContainText('What is sure is matched by itself');
    await page.goto('/centre/matching');
    await expect(page.getByRole('button', { name: /^Demo Scheme Green.*Every claim has its bill/ })).toHaveCount(3);

    // Paid short: ask to let it go. The other person is not here, so the same one cannot say yes.
    const rest = page.getByTestId('rest').first();
    await rest.getByRole('button', { name: /^Let it go/ }).click();
    await rest.getByLabel('Why do we let it go?').fill('Too small to ask for');
    await rest.getByRole('button', { name: 'Ask a second person' }).click();
    await expect(done(page)).toContainText('waits for a second person');

    // Plans
    await page.goto('/centre/plans');
    await expect(page.getByRole('heading', { name: '1 patient has missed a day' })).toBeVisible();
    await page.getByTestId('owing').getByRole('button', { name: /^Pay in parts/ }).first().click();
    await expect(page.getByRole('list', { name: 'The parts' }).getByRole('listitem')).not.toHaveCount(0);
    await looksRight(page, 'matching-plans');
    await press(page, 'Offer it to the patient');
    await expect(done(page)).toContainText('The patient can say yes now');
    await page.getByRole('button', { name: 'Overview for Ayesha Patel' }).click();
    await expect(page.getByRole('heading', { name: /^Your bills on/ })).toBeVisible();
    await looksRight(page, 'matching-statement');

    // The patient says yes.
    const me = await someone(browser);
    await signIn(me, mother);
    await me.getByLabel('Your birth date').fill('1989-06-14');
    await me.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(me.getByLabel('Your birth date')).toHaveCount(0);
    await me.goto('/me/money');
    await expect(me.getByRole('heading', { name: /^Pay R.* in 2 parts\?$/ })).toBeVisible();
    await looksRight(me, 'matching-patient');
    await me.getByRole('button', { name: 'Yes, I pay in parts' }).click();
    await expect(done(me)).toContainText('You pay in parts');
    await expect(me.getByRole('heading', { name: /^Next: / })).toBeVisible();
});
