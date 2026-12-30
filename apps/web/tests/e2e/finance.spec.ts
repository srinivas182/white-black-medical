import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
/** The new page is there when its button is marked. */
const part = async (page: Page, name: string) => {
    const button = page.getByRole('navigation', { name: 'Parts of finance' }).getByRole('button', { name, exact: true });
    await button.click();
    await expect(button).toHaveAttribute('aria-current', 'page', { timeout: 15_000 });
};

async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('the owner looks after costs, the bank, the shares, and closes a month', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, doctor] = [number(), number()];
    const centre = `Money ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--finance=${doctor}`]);
    await enter(page, owner, centre);
    await menu(page, 'Finance');
    await expect(page.getByRole('heading', { name: 'What waits' })).toBeVisible();
    await press(page, 'Received and costs: show table');
    await expect(page.getByRole('columnheader', { name: 'Costs' })).toBeVisible();
    await press(page, 'Received and costs: show chart');
    await looksRight(page, 'finance');

    // A cost of somebody else gets a yes. A new one is written down and paid.
    await part(page, 'Costs');
    await press(page, 'Open Repair of the printer, R895');
    await press(page, 'Yes, this is right');
    await expect(done(page)).toContainText('You said yes');
    await looksRight(page, 'finance-costs');
    await press(page, 'Write down a cost');
    await press(page, 'Save the cost');
    await expect(page.getByText('Choose what it is for.')).toBeVisible();
    await press(page, 'Insurance');
    await page.getByLabel(/^Amount/).fill('1 234,50');
    await page.getByLabel(/^From whom/).fill('Shield Cover');
    await looksRight(page, 'finance-cost-new');
    await press(page, 'Save the cost');
    await expect(done(page)).toContainText('Written down');
    await press(page, 'Open Insurance, R1 234,50');
    await press(page, 'We paid it');
    await expect(done(page)).toContainText('Marked as paid');

    // The bank: one that is nearly right, one that nobody wrote down, and one that is undone.
    await part(page, 'Bank');
    await expect(page.getByRole('heading', { name: /lines wait/ })).toBeVisible();
    await looksRight(page, 'finance-bank');
    await press(page, /^Maybe yes: Card money/);
    await expect(done(page)).toContainText('Matched');
    const fee = page.getByRole('listitem').filter({ hasText: 'MONTHLY ACCOUNT FEE' }).first();
    await fee.getByRole('button', { name: /^Choose by hand/ }).click();
    await fee.getByRole('button', { name: 'A new cost' }).click();
    await fee.getByLabel('Name').fill('Account fee');
    await fee.getByRole('button', { name: 'Make it a cost' }).click();
    await expect(done(page)).toContainText('It is a cost now');
    await press(page, 'Done');
    await expect(page.getByText('Cost: Account fee').first()).toBeVisible();
    await page.getByRole('listitem').filter({ hasText: 'Cost: Account fee' }).last().getByRole('button', { name: /^Undo/ }).click();
    await expect(done(page)).toContainText('Undone');

    // The month before last still waits for the doctor, who asks.
    await part(page, 'Doctors');
    await press(page, 'Month before');
    await expect(page.getByText('Waits for the doctor').first()).toBeVisible({ timeout: 15_000 });
    await looksRight(page, 'finance-doctors');
    const other = await someone(browser);
    await enter(other, doctor, centre);
    await menu(other, 'My share');
    await looksRight(other, 'my-share');
    await press(other, /^Open [A-Z][a-z]+ \d{4}$/);
    await expect(other.getByRole('heading', { name: 'Line by line' })).toBeVisible();
    await expect(other.getByText('Khumalo')).toHaveCount(0);
    await looksRight(other, 'my-statement');
    await press(other, 'I have a question');
    await other.getByLabel(/^What do you want to know/).fill('I worked one Saturday more.');
    await press(other, 'Send the question');
    await expect(done(other)).toContainText('Your question is there');

    await page.reload();
    await expect(page.getByText('I worked one Saturday more.')).toBeVisible();
    await press(page, 'Add an amount for Dr Anele Mokoena');
    await page.getByRole('textbox', { name: /^Amount/ }).fill('500');
    await page.getByLabel(/^What for/).fill('One Saturday');
    await press(page, 'Add it');
    await expect(done(page)).toContainText('Added');
    await press(page, 'Send the statement to Dr Anele Mokoena');
    await expect(done(page)).toContainText('The statement is there');
    await other.goto('/centre/my-share');
    await press(other, /^Open [A-Z][a-z]+ \d{4}$/);
    await expect(other.getByText('One Saturday')).toBeVisible();
    await press(other, 'Yes, this is right');
    await expect(done(other)).toContainText('You said yes');
    await other.close();

    // Close it. After that it can only be opened with a reason.
    await part(page, 'Month');
    await press(page, 'Month before');
    await expect(page.getByRole('button', { name: /^Close [A-Z]/ })).toBeVisible();
    await looksRight(page, 'finance-month');
    await page.getByLabel(/^I looked at the numbers/).check();
    await press(page, /^Close [A-Z]/);
    await expect(done(page)).toContainText('is closed');
    await looksRight(page, 'finance-month-closed');
    const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'File for the accountant' }).click()]);
    const text = readFileSync(await file.path(), 'utf8');
    expect(text).toContain('Rent and rooms: Rent of the rooms');
    expect(text).not.toContain('Khumalo');
    await press(page, 'Paper');
    await expect(page.getByRole('heading', { name: 'Shares of doctors' })).toBeVisible();
    await looksRight(page, 'finance-paper');
    await press(page, 'Back');
    await press(page, 'Open the month again');
    await page.getByLabel('Why?').fill('A bill was forgotten');
    await press(page, 'Open it now');
    await expect(done(page)).toContainText('is open again');
});

test('the money check says what does not fit, and somebody writes why', async ({ page }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Check ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--finance=']);
    await enter(page, owner, centre);
    await menu(page, 'Finance');
    await part(page, 'Money check');
    await expect(page.getByText(/of 10 days in a row$/)).toBeVisible();
    // The deposit of five days ago can be of the month before.
    if (await page.getByText('A deposit was not seen at the bank').count() === 0) await press(page, 'Month before');
    await expect(page.getByText('A deposit was not seen at the bank')).toBeVisible({ timeout: 15_000 });
    await looksRight(page, 'money-check');
    const open = page.getByRole('heading', { name: /do(es)? not fit$/ });
    const before = await open.innerText();
    await press(page, /^I looked at it: A deposit was not seen at the bank/);
    await press(page, 'Write it down');
    await expect(page.getByText('Write what you found, up to 200 letters.')).toBeVisible();
    await page.getByLabel('What did you find?').fill('The bank was closed. It goes there tomorrow.');
    await press(page, 'Write it down');
    await expect(done(page)).toContainText('Written down');
    await expect(open).not.toHaveText(before);
    await expect(page.getByText('The bank was closed. It goes there tomorrow.')).toHaveCount(1);
    await press(page, 'Written down and seen: show table');
    await expect(page.getByRole('columnheader', { name: 'Not yet' })).toBeVisible();
    const [file] = await Promise.all([page.waitForEvent('download'), page.getByRole('link', { name: 'As a file' }).click()]);
    const text = readFileSync(await file.path(), 'utf8');
    expect(text).toContain('It goes there tomorrow');
    expect(text).not.toContain('Khumalo');
    await press(page, 'Print the list');
    await expect(page.getByRole('heading', { name: 'Money check', exact: true })).toBeVisible();
    await looksRight(page, 'money-check-paper');
    await press(page, 'Back');
    await expect(page.getByRole('navigation', { name: 'Parts of finance' })).toBeVisible();
    // On the last day of a month the safe has to be counted too. Then this part is open already.
    const again = page.getByRole('button', { name: /^Open again: A deposit was not seen/ }).filter({ visible: true }).first();
    if (!(await again.isVisible())) await page.getByText('Safe and deposits').click();
    await again.click();
    await expect(done(page)).toContainText('It is open again');

    // A bill in two parts: the bank shows R40 of R90.
    await part(page, 'Costs');
    await press(page, 'Write down a cost');
    await press(page, 'Insurance');
    await page.getByLabel(/^Amount/).fill('90');
    await page.getByLabel(/^From whom/).fill('Shield Cover');
    await press(page, 'Save the cost');
    await expect(done(page)).toContainText('Written down');
    await part(page, 'Bank');
    await press(page, 'Read a file');
    const now = new Date(Date.now() + 2 * 3_600_000).toISOString().slice(0, 10);
    await page.getByLabel(/^File of your bank/).setInputFiles({ name: 'bank.csv', mimeType: 'text/csv', buffer: Buffer.from(`Account Number,62000004417\nDate,Description,Amount\n${now},SHIELD PART ONE,-40.00\n`) });
    await press(page, 'Read the file');
    await expect(done(page)).toContainText('One new line');
    const line = page.getByRole('listitem').filter({ hasText: 'SHIELD PART ONE' }).first();
    await line.getByRole('button', { name: /^Choose by hand/ }).click();
    await line.getByRole('checkbox', { name: /Shield Cover/ }).check();
    await expect(line.getByText('A part. R50 stays open.')).toBeVisible();
    await looksRight(page, 'finance-bank-part');
    await line.getByRole('button', { name: 'It is a part' }).click();
    await expect(done(page)).toContainText('Matched');
    await part(page, 'Costs');
    await press(page, 'Open Insurance, R90');
    await expect(page.getByText('R40 is paid, R50 is open')).toBeVisible();
});

test('the owner reads a bank file and agrees a share', async ({ page }) => {
    test.setTimeout(180_000);
    const owner = number();
    const centre = `Bank ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--finance=']);
    await enter(page, owner, centre);
    await menu(page, 'Finance');
    await part(page, 'Bank');
    const file = (account: string) => ({ name: 'bank.csv', mimeType: 'text/csv', buffer: Buffer.from(`Account Number,${account}\nDate,Description,Amount\n01/02/${new Date().getFullYear() - 1},LOAN OF THE OWNER,25000.00\n`) });
    await press(page, 'Read a file');
    await page.getByLabel(/^File of your bank/).setInputFiles({ name: 'photo.csv', mimeType: 'text/csv', buffer: Buffer.from('nothing') });
    await press(page, 'Read the file');
    await expect(page.getByRole('alert').filter({ hasText: 'We do not find the columns' })).toBeVisible();
    await page.getByLabel(/^File of your bank/).setInputFiles(file('99900001234'));
    await press(page, 'Read the file');
    await expect(page.getByText('This file is of another account, ending in 1234.')).toBeVisible();
    await page.getByLabel('Yes, this account belongs to the centre too').check();
    await press(page, 'Read the file');
    await expect(done(page)).toContainText('One new line');

    await part(page, 'Doctors');
    await press(page, 'What we agreed with Dr Anele Mokoena');
    await page.getByLabel(/^Share of the doctor/).fill('65');
    await expect(page.getByText('R325')).toBeVisible();
    await looksRight(page, 'finance-share');
    await press(page, 'Save what we agreed');
    await expect(done(page)).toContainText('It counts for bills of Dr Anele Mokoena');
});
