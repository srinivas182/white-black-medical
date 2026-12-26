import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
/** A day from today, as the box for a date wants it. */
const inDays = (n: number) => { const d = new Date(); d.setDate(d.getDate() + n); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };

test('a nurse calls who is late, gives vaccines, and ends a pregnancy in silence', async ({ page }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Programmes ${owner.slice(4)}`;
    artisan('demo:centre', owner, centre, '--programmes');
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Programmes');
    await expect(page.getByRole('heading', { name: /patients need a call/ })).toBeVisible();
    await looksRight(page, 'plan-board');
    await page.getByRole('button', { name: 'Call the first' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Choose what came of it.')).toBeVisible();
    await page.getByRole('button', { name: 'Nobody answered' }).click();
    await looksRight(page, 'plan-call');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');

    // The baby, with today's vaccines
    await page.getByLabel('Programme', { exact: true }).selectOption('vaccines');
    await page.getByRole('button', { name: 'Open Vaccines of a child of Amo Dube' }).filter({ visible: true }).click();
    await expect(page.getByRole('heading', { name: 'Amo Dube' })).toBeVisible();
    await page.getByRole('button', { name: 'Write down: 6 weeks' }).click();
    for (const name of ['Polio drops, dose 1', 'Rotavirus, dose 1', '6-in-1, dose 1']) {
        await page.getByRole('button', { name: `${name}: Given now` }).click();
        await page.getByLabel(`Batch of ${name}`).fill('B-17');
    }
    await page.getByRole('button', { name: 'Pneumococcal, dose 1: Not given' }).click();
    await page.getByLabel('Why?', { exact: true }).selectOption('stock');
    await looksRight(page, 'plan-vaccines');
    await page.getByRole('button', { name: 'Save and sign' }).click();
    await expect(done(page)).toContainText('Written down');
    await page.getByRole('button', { name: /what is over/ }).click();
    await expect(page.getByText('Rotavirus, dose 1: given here, batch B-17')).toBeVisible();
    await looksRight(page, 'plan-baby');

    // Another child: first the booklet
    await page.getByRole('button', { name: 'All', exact: true }).click();
    await page.getByRole('button', { name: 'Copy the booklet', exact: true }).click();
    await page.getByRole('button', { name: /^Open Vaccines of a child of Themba/ }).filter({ visible: true }).click();
    await expect(page.getByRole('heading', { name: 'First the booklet' })).toBeVisible();
    await page.getByRole('button', { name: 'Write down: 6 weeks' }).click();
    await expect(page.getByText(/Rotavirus, dose 1 is not given any more/)).toHaveCount(0);
    await page.getByRole('button', { name: 'Rotavirus, dose 1: Not given' }).click();
    await expect(page.getByText(/Rotavirus, dose 1 is not given any more/)).toBeVisible();
    await expect(page.getByRole('button', { name: 'Rotavirus, dose 1: Given now' })).toHaveCount(0);

    // A new programme for Lerato
    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Lerato Khumalo' }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'Care programmes', exact: true }).click();
    await page.getByRole('button', { name: 'Pregnancy' }).click();
    await page.getByRole('button', { name: 'Begin the programme' }).click();
    await expect(page.getByText('Choose the day.')).toBeVisible();
    await expect(page.getByText('Ask first, then tick the box.')).toBeVisible();
    await page.getByLabel('Expected day of birth').fill(inDays(100));
    await page.getByLabel('I asked, and the answer was yes').check();
    await looksRight(page, 'plan-new');
    await page.getByRole('button', { name: 'Begin the programme' }).click();
    await expect(done(page)).toContainText('The programme has begun');
    await looksRight(page, 'plan-pregnancy');
    await page.getByRole('button', { name: 'End the programme' }).click();
    await page.getByRole('button', { name: 'The pregnancy ended' }).click();
    await expect(page.getByText(/We send no message at all/)).toBeVisible();
    await looksRight(page, 'plan-stop');
    await page.getByRole('button', { name: 'End the programme' }).first().click();
    await expect(done(page)).toContainText('The programme has ended');
});

test('a mother sees what comes next, and gives a list to a neighbour who helps', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, mother, helper] = [number(), number(), number()];
    artisan('demo:centre', owner, `Family ${owner.slice(4)}`, `--family=${mother}`);
    const enter = async (p: typeof page, phone: string) => { await signIn(p, phone); await expect(p).not.toHaveURL(/sign-in/); };
    await enter(page, mother);
    await page.getByLabel(/birth date/i).fill('1991-04-17');
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await page.getByRole('button', { name: 'What comes next' }).click();
    await expect(page.getByRole('heading', { name: 'Vaccines, Amo' })).toBeVisible();
    await looksRight(page, 'plan-mother');
    await page.getByRole('button', { name: 'Help at home' }).click();
    await page.getByRole('button', { name: 'Make a list' }).click();
    await page.getByRole('button', { name: 'Give the list' }).click();
    await expect(page.getByText('Type the name of who helps.')).toBeVisible();
    await page.getByLabel('Name of who helps').fill('Nomsa');
    await page.getByLabel('Phone of who helps').fill(helper);
    await page.getByLabel('Call this person if something is wrong').fill('Sister Thandi');
    await page.getByLabel('Phone number to call').fill('0825550111');
    await page.getByLabel('Number 1', { exact: true }).fill('White tablet, one, with food');
    await page.getByRole('button', { name: 'Number 1: Evening' }).click();
    await page.getByRole('button', { name: 'One more' }).click();
    await page.getByLabel('Number 2', { exact: true }).fill('Walk to the gate and back');
    await looksRight(page, 'home-form');
    await page.getByRole('button', { name: 'Give the list' }).click();
    await expect(done(page)).toContainText('The list is ready');

    const neighbour = await someone(browser);
    await enter(neighbour, helper);
    await neighbour.goto('/me/home');
    await expect(neighbour.getByRole('heading', { name: 'Zanele asks for your help at home' })).toBeVisible();
    await expect(neighbour.getByText('White tablet')).toHaveCount(0);
    await neighbour.getByRole('button', { name: 'Yes, I help' }).click();
    await neighbour.getByRole('button', { name: 'Done: White tablet, one, with food, morning', exact: true }).click();
    await expect(neighbour.getByText('1 of 3 done')).toBeVisible();
    await neighbour.getByRole('button', { name: 'Note or not done: Walk to the gate and back, morning' }).click();
    await neighbour.getByLabel(/^A short note/).fill('It rains');
    await neighbour.getByRole('button', { name: 'It was not done' }).click();
    await expect(neighbour.getByText('It rains')).toBeVisible();
    await looksRight(neighbour, 'home-helper');

    await page.reload();
    await expect(page.getByText('Today: 1 of 3 done')).toBeVisible();
    await expect(page.getByText(/Not done. It rains/)).toBeVisible();
    await looksRight(page, 'home-given');
    await page.getByRole('button', { name: 'Close the list of Nomsa' }).click();
    await page.getByRole('button', { name: 'Yes, close it' }).click();
    await expect(done(page)).toContainText('The list is closed');
    await neighbour.reload();
    await expect(neighbour.getByText('White tablet')).toHaveCount(0);
});
