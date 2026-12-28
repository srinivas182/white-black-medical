import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

test('A doctor learns one step, finds an answer and becomes the champion, and HQ sees who to call', async ({ page, browser }) => {
    test.setTimeout(180_000);
    const [owner, patient, phone] = [number(), number(), number()];
    const name = `Learn ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, name, `--letters=${patient}`], { timeout: 120_000 });
    execFileSync('php', ['artisan', 'demo:teach', owner, '--ask'], { timeout: 60_000 });
    execFileSync('php', ['artisan', 'hq:add', phone, 'Lindiwe Maseko', 'hq-super-admin']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(name) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(name) }).click();
    await page.getByRole('button', { name: 'Read and answer' }).click();

    // Nobody becomes a champion without an own yes.
    await expect(page.getByTestId('asked')).toContainText('HQ sees your name and your centre');
    await looksRight(page, 'teach-learn');
    await page.getByRole('button', { name: 'Yes, I do it' }).click();
    await expect(done(page)).toContainText('You are the champion');
    await expect(page.getByText('Colleagues see your name here.')).toBeVisible();

    // One step: a wrong answer says so and is not kept, the right one goes on.
    await page.getByRole('button', { name: 'Go on', exact: true }).click();
    const step = page.getByTestId('step');
    await expect(step.getByRole('heading', { name: 'Read one result after the other' })).toBeVisible();
    await looksRight(page, 'teach-step');
    await step.getByRole('button', { name: 'Check my answer' }).click();
    await expect(step.getByRole('alert')).toContainText('Choose one');
    await step.getByText('Because you have to print them').click();
    await step.getByRole('button', { name: 'Check my answer' }).click();
    await expect(step.getByRole('alert')).toContainText('Not this one');
    await step.getByText('Because others can see the screen').click();
    await step.getByRole('button', { name: 'Check my answer' }).click();
    await expect(step.getByRole('heading', { name: 'Yes, that is it' })).toBeVisible();
    await step.getByRole('button', { name: 'Go on' }).click();
    await expect(step.getByRole('heading', { name: 'When you are away' })).toBeVisible();
    await step.getByRole('button', { name: 'Watch it' }).click();
    await expect(step.getByRole('button', { name: 'Play' })).toBeVisible();
    await step.getByRole('button', { name: 'All steps' }).click();

    // An answer in three lines, and words that are missing.
    await page.getByLabel('What do you look for?').fill('holiday');
    const answer = page.getByTestId('answer').first();
    await answer.getByRole('button', { name: 'Somebody reads for me', exact: true }).click();
    await expect(answer).toContainText('Ask your colleague first');
    await answer.getByRole('button', { name: /^Yes, this helped/ }).click();
    await expect(answer).toContainText('Good.');
    await page.getByLabel('What do you look for?').fill('fax machine');
    await page.getByRole('button', { name: 'Tell HQ' }).click();
    await expect(page.getByText('HQ sees it when several centres look for the same.')).toBeVisible();
    await expect(page.getByTestId('person').first()).toBeVisible();

    // HQ sees the name, because she said yes.
    const hq = await (await browser.newContext({ ...test.info().project.use })).newPage();
    await signIn(hq, phone);
    await hq.getByRole('button', { name: /HQ/ }).first().click();
    await setUpSecondStep(hq);
    await hq.goto('/hq');
    await menu(hq, 'Training');
    await hq.getByRole('button', { name: 'Lessons about results' }).click();
    await expect(hq.getByRole('heading', { name: 'Where training and trouble meet' })).toBeVisible();
    await looksRight(hq, 'teach-hq');
    await hq.getByRole('button', { name: 'Write news for them' }).click();
    await hq.getByLabel('What is new?').fill(`News ${phone.slice(4)}`);
    await hq.getByLabel('In a few simple words').fill('Look at the list of results once a day.');
    await hq.getByRole('button', { name: 'Show it to the champions' }).click();
    await expect(done(hq)).toContainText('The champions can read it');
    await page.reload();
    await expect(page.getByText(`News ${phone.slice(4)}`)).toBeVisible();
    await hq.context().close();
});
