import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { codeOf, done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

test('a centre asks, HQ answers, and looks inside only after a yes', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const centre = `Support ${number().slice(4)}`;
    const owner = number();
    execFileSync('php', ['artisan', 'demo:centre', owner, centre]);
    await signIn(page, owner);
    const enter = () => page.getByRole('button', { name: new RegExp(centre) }).click();
    await enter();
    await setUpSecondStep(page);
    await enter();
    await menu(page, 'Prices');
    await expect(page.getByRole('heading', { level: 1, name: /Prices$/ })).toBeVisible();
    await page.getByRole('button', { name: 'Ask me' }).click();
    const box = page.getByRole('dialog', { name: 'Ask me' });
    await box.getByLabel('Type your question').fill('wrong invoice');
    await box.getByRole('button', { name: 'There is a mistake on a bill' }).click();
    await expect(box.getByText('A finished bill never changes.', { exact: false })).toBeVisible();
    await looksRight(page, 'ask-me');
    await box.getByLabel('Type your question').fill('chest pain');
    await expect(box.getByRole('link', { name: /10177/ })).toBeVisible();
    await box.getByRole('button', { name: 'Ask a person' }).click();
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(page.getByText('Choose what it is about.')).toBeVisible();
    await page.getByLabel('What is it about?').selectOption({ label: 'Messages to patients' });
    await page.getByLabel('Your question').fill('Our reminders do not arrive since Monday. We changed nothing.');
    await page.getByRole('button', { name: /^We cannot work/ }).click();
    await looksRight(page, 'help-ask');
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(done(page)).toContainText('is sent');
    const nr = /Question (\d+)/.exec(await page.getByRole('heading', { name: /^Question \d+/ }).innerText())![1]!;

    const hq = await someone(browser);
    const hqPhone = number();
    execFileSync('php', ['artisan', 'hq:add', hqPhone, 'Lindiwe Maseko', 'hq-support']);
    await signIn(hq, hqPhone);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(hq);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await menu(hq, 'Help');
    await looksRight(hq, 'hq-help');
    const open = () => hq.getByRole('button', { name: `Open question ${nr}`, exact: true }).filter({ visible: true }).click();
    await open();
    for (const part of ['Settings and connections', 'Team and roles', 'If messages were sent']) await hq.getByRole('checkbox', { name: part }).click();
    await hq.getByLabel('Why? The centre reads this').fill('To see why no message leaves your centre.');
    await looksRight(hq, 'hq-question');
    await hq.getByRole('button', { name: 'Ask the centre' }).click();
    await expect(done(hq)).toContainText('The centre is asked');

    await menu(page, 'My day');
    await expect(page.getByText('Lindiwe Maseko of HQ asks to look inside')).toBeVisible();
    await page.getByRole('button', { name: 'Answer', exact: true }).click();
    await page.getByRole('checkbox', { name: 'Team and roles' }).click();
    await looksRight(page, 'help-yes');
    await page.getByRole('button', { name: 'Yes, for 1 hour' }).click();
    await expect(done(page)).toContainText('HQ can look now');

    await hq.reload();
    await expect(hq.getByRole('button', { name: 'Team and roles' })).toHaveCount(0);
    await hq.getByRole('button', { name: 'Settings and connections' }).click();
    await expect(hq.getByText('You are inside a centre until', { exact: false })).toBeVisible();
    await expect(hq.getByText('Bank details on bills').filter({ visible: true })).toBeVisible();
    await looksRight(hq, 'hq-look');

    await menu(page, 'Activity');
    await expect(page.getByText(/looked at: Settings and connections/).first()).toBeVisible();
    await looksRight(page, 'help-activity');
    await page.getByRole('button', { name: 'Stop it now' }).click();
    await expect(done(page)).toContainText('It is stopped');
    await hq.getByRole('button', { name: 'If messages were sent' }).click();
    await expect(hq.getByText('The time is over, or the centre has stopped it.', { exact: false })).toBeVisible();

    await menu(hq, 'Help');
    await open();
    await hq.getByLabel('Your answer').fill('No SMS service is connected.\nOpen Settings and choose one. Then tap Test.');
    await hq.getByRole('button', { name: 'Send the answer' }).click();
    await expect(done(hq)).toContainText(`Question ${nr} is answered`);
    await menu(page, 'My day');
    await expect(page).toHaveURL(/\/centre$/);
    await page.getByRole('button', { name: /^Ask me/ }).click();
    await page.getByRole('button', { name: 'Read the answer to your question' }).click();
    await page.getByRole('button', { name: `Open question ${nr}`, exact: true }).click();
    await expect(page.getByText('No SMS service is connected.', { exact: false })).toBeVisible();
    await looksRight(page, 'help-answer');
    await page.getByRole('button', { name: 'It is solved' }).click();
    await expect(done(page)).toContainText('Good to hear');
});

test('a wrong birth date, and a number with a new owner', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const code = await codeOf(browser, `Stuck ${number().slice(4)}`, 'Sipho Khumalo');
    const phone = number();
    await signIn(page, phone);
    await page.getByLabel('First name').fill('Sipho');
    await page.getByLabel('Last name').fill('Khumalo');
    // The year is wrong: the paper says 1975.
    await page.getByLabel('Birth date').fill('1957-03-30');
    await page.getByRole('button', { name: 'Save this person' }).click();
    await expect(done(page)).toContainText('Sipho is added');
    await page.goto('/me/help');
    await looksRight(page, 'my-help');

    const later = await someone(browser);
    await signIn(later, phone);
    await later.getByLabel('Your birth date').fill('1975-03-30');
    await later.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(later.getByText('This birth date does not fit.', { exact: false })).toBeVisible();
    await later.getByRole('button', { name: 'I cannot get in' }).click();
    await later.getByRole('button', { name: 'I am the new owner' }).click();
    await expect(done(later)).toContainText('We wait 7 days');
    await expect(later.getByText('You can start on', { exact: false })).toBeVisible();
    await looksRight(later, 'door-stuck');
    await later.getByLabel('Code from the desk').fill(code);
    await later.getByRole('button', { name: 'Use this code' }).click();
    await expect(done(later)).toContainText('The door is open');
});
