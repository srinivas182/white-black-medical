import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

test('a patient sees the likely cost, pays the own part and asks; the desk decides and answers', async ({ page: me, browser }) => {
    test.setTimeout(300_000);
    const [owner, patient] = [number(), number()];
    const centre = `Money ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--money=${patient}`]);

    // My bills, each with one sentence.
    await signIn(me, patient);
    await me.getByLabel('Birth date').fill('1989-06-14');
    await press(me, 'Open');
    await expect(me.getByText('One bill waits for you')).toBeVisible();
    await looksRight(me, 'money-home');
    await press(me, 'See my bills');
    await expect(me.getByRole('heading', { name: 'R145 to pay' })).toBeVisible();
    await expect(me.getByText('The medical aid has it')).toBeVisible();
    await looksRight(me, 'money-mine');
    await me.getByRole('button', { name: /Your part/ }).click();
    await expect(me.getByText('The money at the medical aid is used up.')).toBeVisible();
    await expect(me.getByText('Why do I pay this?')).toBeVisible();
    await looksRight(me, 'money-bill');

    // The desk answers, and decides who pays a rest.
    const desk = await someone(browser);
    await signIn(desk, owner);
    await press(desk, new RegExp(centre));
    await setUpSecondStep(desk);
    await press(desk, new RegExp(centre));
    await menu(desk, 'Bills');
    await press(desk, 'What patients pay (3)');
    await expect(desk.getByRole('heading', { name: '1 patient has a question' })).toBeVisible();
    await looksRight(desk, 'money-desk');
    await press(desk, /^Answer: bill/);
    await desk.getByLabel('Your answer').fill('The visit cost more than what was left. We can split it in two.');
    await press(desk, 'Send my answer');
    await expect(done(desk)).toContainText('Your answer is there');
    await looksRight(desk, 'money-answer');
    await menu(desk, 'Bills');
    await press(desk, 'What patients pay (2)');
    await press(desk, /^Decide: bill/);
    await desk.getByRole('button', { name: 'The rules of the medical aid leave a part to you' }).click();
    await press(desk, 'Write it down');
    await expect(desk.getByText('Think of this first. The patient may owe nothing.')).toBeVisible();
    await desk.getByLabel(/^I have thought of this/).check();
    await desk.getByLabel(/^Send a message/).uncheck();
    await looksRight(desk, 'money-decide');
    await press(desk, 'Write it down');
    await expect(done(desk)).toContainText('The own part is written down');
    await expect(desk.getByRole('button', { name: 'Take it back' })).toBeVisible();

    // The answer is there. Then the patient pays on the page of the centre.
    await me.reload();
    await expect(me.getByText('We can split it in two', { exact: false })).toBeVisible();
    await press(me, 'Ask about this bill');
    await me.getByLabel('Your question').fill('Thank you, I pay it now.');
    await press(me, 'Send my question');
    await expect(done(me)).toContainText('Your question is at the desk');
    await press(me, 'Pay R145');
    await expect(me).toHaveURL(/\/pay\//);
    await expect(me.getByText('R145').first()).toBeVisible();
    await expect(me.getByText('Nomvula')).toHaveCount(0);
    await looksRight(me, 'money-pay');

    // Before the next visit: the likely cost, for this doctor and this person.
    await me.goto('/me/book');
    await me.getByLabel('Name or town').fill(centre);
    await press(me, 'Find');
    await press(me, new RegExp(`^Book at ${centre}`));
    await press(me, 'Nomvula Khoza');
    await me.getByRole('button', { name: /^Doctor visit/ }).click();
    await me.getByRole('button', { name: /, \d+ free$/ }).nth(2).click();
    await me.getByRole('group', { name: 'Free times' }).getByRole('button').nth(2).click();
    const cost = me.getByRole('region', { name: 'What it costs' });
    await expect(cost).toContainText('Likely, not promised.');
    await expect(cost).toContainText('R300 is left');
    await looksRight(me, 'money-book');
    await press(me, 'Book this visit');
    await expect(done(me)).toContainText('booked');
    await expect(me.getByRole('region', { name: 'What it costs' })).toContainText('Your medical aid decides after the visit.');
    await looksRight(me, 'money-visit');
});
