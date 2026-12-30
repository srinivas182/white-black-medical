import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

async function come(page: Page, phone: string, place: string) {
    await signIn(page, phone);
    const door = page.getByRole('button', { name: new RegExp(place) });
    await door.click();
    await setUpSecondStep(page);
    await door.click();
}

test('the surgeon: yes, mark, three checks and the note', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [desk, patient, surgeon] = [number(), number(), number()];
    const centre = `Hillside ${desk.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', number(), centre, `--beds=${desk}`, `--coming=${patient}`, `--operations=${surgeon}`, '--theatre']);

    await come(page, surgeon, centre);
    await page.goto('/centre/theatre');
    await expect(page.getByRole('heading', { name: 'One yes is missing today' })).toBeVisible();
    await looksRight(page, 'theatre-board');
    await page.getByRole('row', { name: /shoulder/ }).or(page.getByRole('listitem').filter({ hasText: 'shoulder' })).getByRole('button', { name: /^Open/ }).click();

    // The yes, after the talk.
    await page.getByRole('button', { name: 'Write down the yes' }).click();
    await page.getByRole('button', { name: 'Write down the yes' }).click();
    await expect(page.getByText('Talk with this person first, and tick it.')).toBeVisible();
    await page.getByRole('checkbox', { name: /have talked with this person/ }).click();
    await page.getByRole('button', { name: 'Who says yes: The patient' }).click();
    const pad = page.getByTestId('sign-here');
    await pad.scrollIntoViewIfNeeded();
    const box = (await pad.boundingBox())!;
    await page.mouse.move(box.x + 30, box.y + 60);
    await page.mouse.down();
    for (let i = 1; i < 14; i++) await page.mouse.move(box.x + 30 + i * 14, box.y + (i % 2 ? 25 : 70));
    await page.mouse.up();
    await looksRight(page, 'theatre-yes');
    await page.getByRole('button', { name: 'Write down the yes' }).click();
    await expect(done(page)).toContainText('The yes is written down');

    // The mark on the wrong side is refused.
    await page.getByRole('button', { name: 'Write down the mark' }).click();
    await page.getByRole('button', { name: 'Marked side: Right' }).click();
    await page.getByLabel('Where is the mark?').fill('Example: an arrow');
    await page.getByRole('button', { name: 'Awake: Yes' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText(/Stop. The operation is planned for "Left"/)).toBeVisible();
    await page.getByRole('button', { name: 'Marked side: Left' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('The mark fits what is planned');

    // One line after another. A "no" has to be explained.
    await page.getByRole('button', { name: 'Begin the check: Before sleep' }).click();
    await expect(page.getByText('Read aloud. Line 1 of 3')).toBeVisible();
    await looksRight(page, 'theatre-check');
    await page.getByRole('button', { name: 'Yes', exact: true }).click();
    await page.getByRole('button', { name: 'Yes', exact: true }).click();
    await page.getByRole('button', { name: 'No', exact: true }).click();
    await page.getByLabel(/^What is wrong/).fill('Example: a hose is loose');
    await page.getByLabel(/^Who took part/).fill('Dr Moloi, Dr Pillay');
    await page.getByRole('button', { name: 'Finish: before sleep' }).click();
    await expect(page.getByText('Written down, and something is wrong')).toBeVisible();
    await looksRight(page, 'theatre-wrong');
    await page.getByRole('button', { name: 'Read it again: Before sleep' }).click();
    for (let i = 0; i < 3; i++) await page.getByRole('button', { name: 'Yes', exact: true }).click();
    await page.getByLabel(/^Who took part/).fill('Dr Moloi, Dr Pillay');
    await page.getByRole('button', { name: 'Finish: before sleep' }).click();
    await expect(done(page)).toContainText('The check is done');

    // The note of the first operation of the day.
    await page.goto('/centre/theatre');
    await page.getByRole('row', { name: /at the hand/ }).or(page.getByRole('listitem').filter({ hasText: 'at the hand' })).getByRole('button', { name: /^Open/ }).click();
    await page.getByRole('button', { name: 'Go on with the note' }).click();
    await page.getByRole('button', { name: 'Operated side: Right' }).click();
    await expect(page.getByText('Planned was: Left.')).toBeVisible();
    await page.getByRole('button', { name: 'Operated side: Left' }).click();
    await page.getByLabel(/^What the ward has to do/).fill('Example: look at the bandage each hour, and call me when it is wet');
    await looksRight(page, 'theatre-note');
    await page.getByRole('button', { name: 'Sign the note' }).click();
    await expect(done(page)).toContainText('Nobody can change it now');
    await looksRight(page, 'theatre-signed');

    await page.goto('/centre/theatre/forms');
    await expect(page.getByRole('heading', { name: 'Your check counts' })).toBeVisible();
    await looksRight(page, 'theatre-forms');
    await page.getByRole('button', { name: 'Write the check' }).click();
    await page.getByRole('button', { name: 'Down: Before sleep, line 1' }).click();
    await page.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(done(page)).toContainText('Saved for the signature');
    await expect(page.getByText('You wrote it. Another doctor has to read and sign it.')).toBeVisible();

    // The patient has a copy, and takes the yes back at home. The hospital sees it at once.
    const home = await someone(browser);
    await signIn(home, patient);
    await home.getByLabel('Your birth date').fill('1983-02-25');
    await home.getByRole('button', { name: 'Open' }).click();
    await home.getByRole('region', { name: 'Before the operation' }).getByRole('button', { name: 'Open it' }).click();
    await expect(home.getByRole('heading', { name: 'You said yes' })).toBeVisible();
    await looksRight(home, 'theatre-home');
    await home.getByRole('button', { name: 'I do not want this operation' }).click();
    await home.getByRole('button', { name: 'Tell the hospital' }).click();
    await expect(home.getByRole('heading', { name: 'This yes does not count any more' })).toBeVisible();
    await page.goto('/centre/theatre');
    await expect(page.getByRole('heading', { name: 'One person says no' })).toBeVisible();
});
