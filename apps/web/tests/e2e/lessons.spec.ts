import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

test('a clinic takes the starter set, tells a lesson, and two people of HQ make a new set', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, boss, second] = [number(), number(), number()];
    const centre = `Beginner ${owner.slice(5)}`;
    const letters = [...owner.slice(4)].map((d) => 'abcdefghij'[Number(d)]).join('');
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--steps', '--lessons'], { timeout: 120_000 });
    execFileSync('php', ['artisan', 'hq:add', boss, 'Naledi Mokoena', 'hq-super-admin']);
    execFileSync('php', ['artisan', 'hq:add', second, 'Pieter Botha', 'hq-support']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await page.goto('/centre/library');
    await looksRight(page, 'lessons-shelf');
    const set = page.getByTestId('set').filter({ hasText: 'Waiting room (demo)' }).first();
    await set.getByRole('button', { name: /^Take \d cop/ }).click();
    await expect(done(page)).toContainText('Nothing is in use yet');

    await page.getByLabel('Find', { exact: true }).fill('red card');
    await page.getByRole('button', { name: 'We try it: A red card in the drawer (demo)' }).click();
    await expect(done(page)).toBeVisible();
    await expect(page.getByTestId('item').filter({ hasText: 'A red card' })).toContainText('You try it');

    await page.getByRole('button', { name: 'Tell a lesson' }).click();
    await page.getByRole('button', { name: 'Send it to the library' }).click();
    await expect(page.getByText('Choose what it is about.')).toBeVisible();
    await page.getByRole('button', { name: 'Medicine', exact: true }).click();
    await expect(page.getByText('A registered doctor reads it before others see it.')).toBeVisible();
    await page.getByRole('button', { name: 'Waiting and times', exact: true }).click();
    await page.getByLabel('Name for others').fill(`Chairs by the door ${letters}`);
    await page.getByLabel('What went wrong before?').fill('People stood in the door when the room was full.');
    await page.getByLabel('What did you change?').fill('Four chairs stand outside under the roof, and the screen can be seen from there.');
    await page.getByLabel('What was different after?').fill('Nobody stands in the door any more.');
    await page.getByRole('button', { name: 'It is our impression' }).click();
    await page.getByLabel('For how long have you tried it?').selectOption('8');
    await page.getByLabel(/^No patient, no colleague/).check();
    await page.getByLabel(/^We did this ourselves/).check();
    await looksRight(page, 'lessons-tell');
    await page.getByRole('button', { name: 'Send it to the library' }).click();
    await expect(done(page)).toContainText('They never see that it comes from you');

    await page.getByRole('button', { name: 'How others set it' }).click();
    await expect(page.getByTestId('choice').first()).toContainText('Most often: 15 minutes'.slice(11));
    await looksRight(page, 'lessons-choices');

    const enter = async (who: typeof page, phone: string) => {
        await signIn(who, phone);
        await who.getByRole('button', { name: /^HQ/ }).click();
        await setUpSecondStep(who);
        await who.getByRole('button', { name: /^HQ/ }).click();
        await who.goto('/hq/lessons');
    };
    const hq = await someone(browser);
    await enter(hq, boss);
    await looksRight(hq, 'lessons-hq');
    await hq.getByRole('button', { name: 'New starter set' }).click();
    await hq.getByLabel('Name of the set').fill(`Desk ${letters}`);
    await hq.getByLabel('For whom is it, and what is in it?').fill('For a clinic that opens its first desk.');
    await hq.getByRole('button', { name: 'Hospital', exact: true }).click();
    await hq.getByLabel(/^Front desk in the morning \(demo\)/).check();
    await hq.getByRole('button', { name: 'Write the set' }).click();
    await expect(hq.getByText('Choose 2 to 12 things from the shelf.')).toBeVisible();
    await hq.getByLabel(/^Waiting room \(demo\)/).check();
    await hq.getByRole('button', { name: 'Write the set' }).click();
    await expect(done(hq)).toContainText('Another person of HQ reads it');

    const two = await someone(browser);
    await enter(two, second);
    await two.getByRole('button', { name: `Agree: Desk ${letters}` }).click();
    await expect(done(two)).toContainText('Centres see it now');
    await expect(two.getByTestId('set').filter({ hasText: `Desk ${letters}` })).toContainText('Centres see it');
    await two.getByRole('button', { name: `Do not offer: Desk ${letters}` }).click();
    await two.getByLabel('Why?').fill('Only a test');
    await two.getByRole('button', { name: 'Do not offer it', exact: true }).first().click();
    await expect(done(two)).toContainText('The set is not offered any more');
});
