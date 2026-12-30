import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('a patient gets worse, and the doctor is there in time', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, doctor, nurse] = [number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--beds=', `--round=${doctor}`, `--nurse=${nurse}`);
    await come(page, nurse, centre);
    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Tasks by the hour' }).click();
    await expect(page.getByRole('heading', { name: /^Call a doctor for / })).toBeVisible();
    await looksRight(page, 'nurse-shift');

    // Late first. Done with one tap, and it comes back at its next hour.
    await page.getByRole('button', { name: /^Done: Turn to the other side/ }).first().click();
    await expect(done(page)).toContainText('Done');
    await expect(page.getByText('Nothing is late.')).toBeVisible();
    await page.getByRole('button', { name: /^Not now: Walk to the window/ }).click();
    await page.getByRole('button', { name: 'Move it' }).click();
    await expect(page.getByText('Write why it is not possible now.')).toBeVisible();
    await page.getByLabel(/^In your own words/).fill('Is at the X-ray');
    await page.getByRole('button', { name: 'In 2 hours' }).click();
    await page.getByRole('button', { name: 'Move it' }).click();
    await expect(done(page)).toContainText('Moved');
    await expect(page.getByText(/Is at the X-ray/)).toBeVisible();

    // From the score to the doctor. The values stand in the call already.
    await page.locator('section.hero').getByRole('button', { name: 'Call a doctor' }).click();
    await expect(page.getByLabel(/^What happened\?/)).toHaveValue(/The score is/);
    await expect(page.getByLabel(/^How is the patient now\?/)).toHaveValue(/Pulse: 124/);
    await looksRight(page, 'nurse-call');
    await page.getByRole('button', { name: /^Dr Lindiwe Khumalo/ }).click();
    await page.getByLabel(/^What do you need\?/).fill('Please come and look');
    await page.getByRole('button', { name: 'Call now' }).click();
    await expect(done(page)).toContainText('The doctor is called');
    await expect(page.getByText(/A doctor was called after it/)).toBeVisible();
    await looksRight(page, 'nurse-chart');

    const ward = await someone(browser);
    await come(ward, doctor, centre);
    await ward.goto('/centre/beds/round');
    await expect(ward.getByText(/The score is/).first()).toBeVisible();
    await ward.getByRole('button', { name: /^I come to/ }).first().click();
    await expect(done(ward)).toContainText('The ward knows that you come');

    // Measured again: first with a hole, then complete, then a wrong key is corrected.
    await page.getByRole('button', { name: 'Measure', exact: true }).click();
    await page.getByLabel(/^Pulse/).fill('90');
    await looksRight(page, 'nurse-measure');
    await page.getByRole('button', { name: 'Save and sign' }).click();
    await expect(done(page)).toContainText('Saved');
    await expect(page.getByText(/The newest measurement was not complete/)).toBeVisible();
    await page.getByRole('button', { name: 'Measure', exact: true }).click();
    for (const [label, value] of [[/^Blood pressure, upper/, '122'], [/^Blood pressure, lower/, '76'], [/^Pulse/, '9'], [/^Breaths/, '16'], [/^Temperature/, '37,2'], [/^Oxygen/, '97']] as const) await page.getByLabel(label).first().fill(value);
    await page.getByRole('button', { name: 'Awake', exact: true }).click();
    const no = page.getByRole('button', { name: 'No', exact: true });
    if (await no.count()) await no.click();
    await page.getByRole('button', { name: 'Save and sign' }).click();
    await expect(page.getByRole('alert').filter({ hasText: /20|between/ }).first()).toBeVisible();
    await page.getByLabel(/^Pulse/).fill('88');
    await page.getByRole('button', { name: 'Save and sign' }).click();
    await expect(done(page)).toContainText('Saved');
    await expect(page.getByText('Score 0', { exact: false }).first()).toBeVisible();

    await page.getByRole('button', { name: 'Plan', exact: true }).click();
    await page.getByRole('button', { name: 'Another task' }).click();
    await page.getByLabel(/^What is to do\?/).fill('Ask if she drank enough');
    await page.getByRole('button', { name: 'Plan it' }).click();
    await expect(done(page)).toContainText('Planned');
    await expect(page.getByText('Ask if she drank enough')).toBeVisible();
    await page.getByRole('button', { name: 'Hand over' }).click();
    await page.getByRole('button', { name: 'Offer it' }).click();
    await expect(page.getByText('Write what the next one has to know.')).toBeVisible();
});

test('a warning score counts only when a second person has signed it', async ({ page }) => {
    test.setTimeout(200_000);
    const [owner, doctor] = [number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--beds=', `--round=${doctor}`, '--nurse=');
    await come(page, doctor, centre);
    await page.goto('/centre/beds/scores');
    await expect(page.getByRole('heading', { name: '1 in use, 1 waits for a signature' })).toBeVisible();
    await looksRight(page, 'nurse-scores');
    await page.getByRole('button', { name: /^Sign Made-up/ }).click();
    await expect(page.getByText('Compare every number, then tick the box.')).toBeVisible();
    await page.getByRole('checkbox').click();
    await page.getByLabel(/^You sign as/).fill('Clinical lead');
    await page.getByRole('button', { name: /^Sign Made-up/ }).click();
    await expect(done(page)).toContainText('Signed');
    await expect(page.getByRole('heading', { name: '1 in use' })).toBeVisible();

    await page.getByRole('button', { name: 'Write a score' }).click();
    await page.getByLabel(/^Name/).fill('For children');
    await page.getByLabel(/^From where are the numbers/).fill('Our own document');
    await page.getByLabel(/^From which age/).fill('1');
    await page.getByRole('button', { name: 'Pulse', exact: true }).click();
    await page.getByLabel('Pulse, line 1, up to').fill('55');
    await page.getByLabel('Pulse, line 1, points').fill('1');
    await page.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(page.getByText('Not saved. Look for the red words below.')).toBeVisible();
    await looksRight(page, 'nurse-write');
    await page.getByLabel('Pulse, line 2, points').fill('0');
    await page.getByRole('button', { name: 'Line 1: Every 8 hours' }).click();
    await page.getByLabel(/^What has the nurse to do/).fill('Go on');
    await page.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(done(page)).toContainText('Saved');
    await expect(page.getByText('You wrote it. Another person, a doctor, has to read and sign it.')).toBeVisible();
});
