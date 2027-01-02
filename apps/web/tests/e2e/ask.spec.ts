import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...of: string[]) => execFileSync('php', ['artisan', ...of], { timeout: 120_000 });
const enter = async (who: Page, phone: string, place: RegExp) => {
    await signIn(who, phone);
    await who.getByRole('button', { name: place }).click();
    await setUpSecondStep(who);
    await who.getByRole('button', { name: place }).click();
};

test('a doctor asks on the website, books a talk, and sales makes the order', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [phone, sales] = [number(), number()];
    const place = `Ask Practice ${phone.slice(5)}`;
    await page.goto('/');
    await page.getByRole('button', { name: 'Ask me' }).click();
    const box = page.getByRole('dialog', { name: 'Ask me' });
    await box.getByLabel('Type your question').fill('how much does it cost');
    await box.getByRole('button', { name: 'What does it cost?' }).click();
    await expect(box.getByText(/one price a month/)).toBeVisible();
    await looksRight(page, 'site-ask');
    await box.getByRole('button', { name: 'What do I pay?' }).click();
    await box.getByRole('button', { name: 'A medical centre' }).click();
    await box.getByLabel('How many doctors work with you?').fill('3');
    await expect(box.getByTestId('ask-total')).toContainText('a month');
    await looksRight(page, 'site-price');
    await box.getByRole('button', { name: 'Book a talk' }).click();
    await box.getByRole('button', { name: /^(Call me|Book this time)$/ }).click();
    await expect(box.getByText('Type your name.')).toBeVisible();
    await box.getByLabel('Your name').fill('Dr Anele Zulu');
    await box.getByLabel('Phone number').fill(phone);
    await box.getByLabel('Name of your place').fill(place);
    await looksRight(page, 'site-book');
    await box.getByRole('button', { name: 'Call me' }).click();
    await expect(box.getByText('We call you as soon as we can, on a working day.')).toBeVisible();

    const hq = await someone(browser);
    artisan('hq:add', sales, 'Naledi Mokoena', 'hq-sales');
    await enter(hq, sales, /^HQ/);
    await hq.goto('/hq/leads');
    await looksRight(hq, 'leads');
    await hq.getByTestId('lead').filter({ hasText: place }).getByRole('button').click();
    await hq.getByLabel('What did you talk about?').fill('Showed the diary with made-up patients.');
    await hq.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(hq)).toContainText('Written down');
    await hq.getByRole('button', { name: 'Move to Has the price' }).click();
    await expect(done(hq)).toContainText('Moved on');
    await looksRight(hq, 'lead');
    await hq.getByRole('button', { name: 'They said yes: make the order' }).click();
    await hq.getByRole('button', { name: 'Make the order' }).click();
    await expect(hq.getByText('Type the town.')).toBeVisible();
    await hq.getByLabel('Town').fill('Springs');
    await looksRight(hq, 'lead-order');
    await hq.getByRole('button', { name: 'Make the order' }).click();
    await expect(done(hq)).toContainText('The order is made');
});

test('a question without an answer gets one from HQ', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [sales, boss] = [number(), number()];
    const word = `zebra${[...sales.slice(4)].map((d) => 'abcdefghij'[Number(d)]).join('')}`;
    await page.goto('/prices');
    await page.getByRole('button', { name: 'Ask me' }).click();
    const box = page.getByRole('dialog', { name: 'Ask me' });
    const counted = page.waitForResponse((r) => r.url().endsWith('/ask/miss'));
    await box.getByLabel('Type your question').fill(word);
    await expect(box.getByRole('button', { name: 'Let a person call me' })).toBeVisible();
    expect((await counted).status()).toBe(204);

    const hq = await someone(browser);
    artisan('hq:add', sales, 'Naledi Mokoena', 'hq-sales');
    artisan('hq:add', boss, 'Zola Khumalo', 'hq-super-admin');
    await enter(hq, sales, /^HQ/);
    await hq.goto('/hq/questions');
    await hq.getByTestId('miss').filter({ hasText: word }).getByRole('button', { name: 'Write an answer' }).click();
    await hq.getByLabel('The answer').fill('This is only a test.');
    await looksRight(hq, 'questions');
    await hq.getByRole('button', { name: 'Ask for a second look' }).click();
    await expect(done(hq)).toContainText('It waits for a second person');
    await hq.getByTestId('miss').filter({ hasText: word }).getByRole('button', { name: /^Take off/ }).click();

    const other = await someone(browser);
    await enter(other, boss, /^HQ/);
    await other.goto('/hq/questions');
    await other.getByTestId('answer').filter({ hasText: new RegExp(word, 'i') }).getByRole('button', { name: 'I agree' }).click();
    await expect(done(other)).toContainText('The answer counts');
    await page.reload();
    await page.getByRole('button', { name: 'Ask me' }).click();
    await box.getByLabel('Type your question').fill(word);
    await box.getByRole('button', { name: new RegExp(word, 'i') }).click();
    await expect(box.getByText('This is only a test.')).toBeVisible();
    await other.getByTestId('answer').filter({ hasText: new RegExp(word, 'i') }).getByRole('button', { name: /^Take off/ }).click();
    await expect(done(other)).toContainText('The answer is gone');
});
