import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]).toString();
const enter = async (page: Page, phone: string, name: string) => {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(name) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(name) }).click();
};
const step = (page: Page, name: string) => page.getByRole('listitem', { name, exact: true });

test('a centre builds its own steps, and safety stays', async ({ page }) => {
    test.setTimeout(240_000);
    const phone = number();
    const centre = `Steps ${phone.slice(4)}`;
    artisan('demo:centre', phone, centre, '--steps');
    await enter(page, phone, centre);
    await menu(page, 'Steps');
    await expect(page.getByRole('heading', { name: '2 people are on the way' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Open the steps of Ayesha Patel' })).toBeVisible();
    await looksRight(page, 'steps-board');

    await page.getByRole('button', { name: 'New way' }).click();
    await expect(page.getByRole('heading', { name: 'What do you want to begin with?' })).toBeVisible();
    await looksRight(page, 'steps-begin');
    await page.getByRole('button', { name: 'Begin with Small treatment' }).click();

    // Locked: no way to take it out, and it does not move past what it follows.
    await expect(page.getByRole('button', { name: 'Take out: Who is it?' })).toHaveCount(0);
    await page.getByRole('button', { name: 'Move up: Ask about allergies' }).click();
    await expect(page.getByRole('status').filter({ hasText: '"Ask about allergies" comes after "Who is it?".' })).toBeVisible();
    await page.getByRole('button', { name: 'Rules: Who is it?' }).click();
    await expect(page.getByText('It has to stay.')).toBeVisible();
    await looksRight(page, 'steps-locked');
    await page.getByRole('button', { name: 'Close', exact: true }).click();

    await page.getByRole('button', { name: 'Add a step: Before going in' }).click();
    await looksRight(page, 'steps-add');
    await page.getByRole('button', { name: /^Your own step/ }).click();
    await page.getByLabel('Name of the step').fill('Wash the wound');
    await page.getByLabel('Shown as late after').fill('10');
    await page.getByLabel('Photo').selectOption('thing');
    await looksRight(page, 'steps-rules');
    await page.getByRole('button', { name: 'Close', exact: true }).click();
    await page.getByRole('button', { name: 'Move down: Wash the wound' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'Wash the wound stands at' })).toBeVisible();
    await page.getByRole('button', { name: /^Only some services/ }).click();
    await page.getByRole('button', { name: 'Wound dressing' }).click();

    await page.getByRole('button', { name: 'Try it', exact: true }).click();
    await expect(page.getByText(/^Step 1 of 9/)).toBeVisible();
    await looksRight(page, 'steps-try');
    for (let i = 0; i < 9; i++) await page.getByRole('button', { name: 'Done, next' }).click();
    await expect(page.getByRole('heading', { name: 'Thandi goes home' })).toBeVisible();
    await page.getByRole('button', { name: 'Close', exact: true }).click();

    await page.getByRole('button', { name: 'Use it from now on' }).click();
    await looksRight(page, 'steps-start');
    await page.getByRole('button', { name: 'Yes, from now on' }).click();
    await done(page);
    await expect(page.getByText('Version 1')).toBeVisible();
    await looksRight(page, 'steps-build');

    // Change it, then go back to the first version.
    await page.getByRole('button', { name: 'Take out: Wash the wound' }).click();
    await page.getByRole('button', { name: 'Use it from now on' }).click();
    await page.getByRole('button', { name: 'Yes, from now on' }).click();
    await expect(page.getByText('Version 2')).toBeVisible();
    await expect(page.getByRole('listitem', { name: 'Wash the wound', exact: true })).toHaveCount(0);
    await page.getByRole('button', { name: 'Take version 1 again' }).click();
    await expect(step(page, 'Wash the wound')).toBeVisible();
});

test('a visit goes its way, with an answer, a signature and a reason', async ({ page }) => {
    test.setTimeout(240_000);
    const phone = number();
    const centre = `Way ${phone.slice(4)}`;
    artisan('demo:centre', phone, centre, '--steps');
    await enter(page, phone, centre);
    await menu(page, 'Steps');
    await page.getByRole('button', { name: 'New way' }).click();
    await page.getByRole('button', { name: 'Begin with Small treatment' }).click();
    // The signature stands in the room, and no values are asked for here.
    await page.getByRole('button', { name: 'Take out: Measure' }).click();
    await page.getByRole('button', { name: /^Only some services/ }).click();
    await page.getByRole('button', { name: 'Doctor visit', exact: true }).click();
    await page.getByRole('button', { name: 'Use it from now on' }).click();
    await page.getByRole('button', { name: 'Yes, from now on' }).click();
    await done(page);

    await menu(page, 'Steps');
    await page.getByRole('button', { name: 'Open the steps of Johan Botha' }).click();
    // Who is here already keeps the way with which the visit began.
    await expect(page.getByRole('heading', { name: 'Johan Botha' })).toBeVisible();
    await expect(page.getByText(/^Doctor visit\. /)).toBeVisible();
    await expect(step(page, 'Consent for a treatment')).toHaveCount(0);
    await looksRight(page, 'steps-visit');

    // Somebody new arrives: Nomsa, booked for today.
    await menu(page, 'Diary');
    await page.getByRole('button', { name: /^Open the visit of Nomsa Dlamini/ }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'Has arrived' }).click();
    await expect(page.getByText('Next: Who is it?')).toBeVisible();
    await looksRight(page, 'steps-card');
    await page.getByRole('button', { name: 'Goes in' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'First: "Who is it?".' })).toBeVisible();
    await page.getByRole('button', { name: 'Open the steps' }).click();
    await step(page, 'Who is it?').getByRole('button', { name: 'Save this step' }).click();
    await expect(page.getByText('Choose one.')).toBeVisible();
    await page.getByRole('button', { name: 'Card with a photo seen' }).click();
    await page.getByRole('button', { name: 'Save this step' }).click();
    await page.getByRole('button', { name: 'Yes, there are' }).click();
    await page.getByLabel('What, and what happened?').fill('Peanuts: swollen lips');
    await looksRight(page, 'steps-answer');
    await page.getByRole('button', { name: 'Save this step' }).click();
    await expect(page.getByText('Peanuts: swollen lips')).toBeVisible();
    await page.getByRole('button', { name: 'Goes in' }).click();

    const consent = step(page, 'Consent for a treatment');
    await expect(consent.getByTestId('sign-here')).toBeVisible();
    await consent.getByRole('button', { name: 'Save this step' }).click();
    await expect(page.getByText('Please sign first.')).toBeVisible();
    await consent.getByLabel('What is done, and what can go wrong?').fill('Small cut to let the pus out. It can bleed or hurt for two days.');
    await expect(page.getByText('Write down what the person agrees to.')).toHaveCount(0);
    // In the middle: at the edge the menu of the phone lies over it.
    await consent.getByTestId('sign-here').evaluate((e) => e.scrollIntoView({ block: 'center' }));
    const b = (await consent.getByTestId('sign-here').boundingBox())!;
    await page.mouse.move(b.x + b.width * 0.2, b.y + b.height * 0.6);
    await page.mouse.down();
    for (let i = 1; i <= 24; i++) await page.mouse.move(b.x + b.width * (0.2 + i * 0.022), b.y + b.height * (0.6 + Math.sin(i) * 0.25));
    await page.mouse.up();
    await expect(page.getByText('Please sign first.')).toHaveCount(0);
    await looksRight(page, 'steps-sign');
    await consent.getByRole('button', { name: 'Save this step' }).click();
    await expect(page.getByRole('img', { name: 'Signature of Nomsa Dlamini' })).toBeVisible();

    await page.getByRole('button', { name: 'Leave out: Explain and agree' }).click();
    await page.getByRole('button', { name: 'Yes, leave it out' }).click();
    await expect(page.getByText('Say why this step is left out.')).toBeVisible();
    await page.getByLabel('Why?').fill('Came back tomorrow with her sister');
    await looksRight(page, 'steps-skip');
    await page.getByRole('button', { name: 'Yes, leave it out' }).click();
    await expect(page.getByText('Came back tomorrow with her sister')).toBeVisible();
    await page.getByRole('button', { name: 'Take back: Explain and agree' }).click();
    await page.getByLabel('What was wrong?').fill('Wrong person');
    await page.getByRole('button', { name: 'Yes, open it again' }).click();
    await done(page);
    await looksRight(page, 'steps-done');
});
