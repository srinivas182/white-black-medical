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

test('before an operation: words, hours and questions at home, and who needs a person', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [desk, patient, surgeon] = [number(), number(), number()];
    const centre = `Hillside ${desk.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', number(), centre, `--beds=${desk}`, `--coming=${patient}`, `--operations=${surgeon}`]);

    await signIn(page, patient);
    await page.getByLabel('Your birth date').fill('1983-02-25');
    await page.getByRole('button', { name: 'Open' }).click();
    await page.getByRole('region', { name: 'Before the operation' }).getByRole('button', { name: 'Open it' }).click();
    await expect(page.getByRole('heading', { name: 'Before the operation of Nomvula' })).toBeVisible();
    await expect(page.getByText('01:30')).toBeVisible();
    await expect(page.getByText('08:00', { exact: true })).toBeVisible();
    await expect(page.getByText('Example: yes, until you go to sleep.')).toBeVisible();
    await looksRight(page, 'operation-home');

    await page.getByRole('button', { name: 'I know until when I may eat and drink' }).click();
    await expect(done(page)).toContainText('Good, you know the times');
    await page.getByRole('button', { name: 'Send my answers' }).click();
    await expect(page.getByText('Choose an answer.', { exact: false }).first()).toBeVisible();
    for (const [question, answer] of [[/sleep for an operation/, 'No'], [/problem with it/, 'I do not know'], [/loose teeth/, 'No']] as const) {
        await page.getByRole('group', { name: question }).getByRole('button', { name: new RegExp(`: ${answer}$`) }).click();
    }
    await page.getByLabel('Example: who takes you home?').fill('My daughter');
    await page.getByRole('button', { name: 'Send my answers' }).click();
    await expect(done(page)).toContainText('The hospital can read it now');
    await page.getByRole('button', { name: 'isiZulu' }).click();
    await expect(page.getByRole('heading', { name: '[isiZulu, made up] What will be done' })).toBeVisible();
    await page.getByRole('button', { name: 'I have read it' }).click();
    await expect(done(page)).toContainText('This is not a yes');
    await expect(page.getByRole('heading', { name: 'Nomvula is ready' })).toBeVisible();
    await looksRight(page, 'operation-ready');

    const other = await someone(browser);
    await come(other, surgeon, centre);
    await other.goto('/centre/operations');
    await expect(other.getByRole('heading', { name: 'One person does not know until when to eat' })).toBeVisible();
    await looksRight(other, 'operation-board');
    await other.getByRole('button', { name: 'Open: Nomvula Sibiya' }).click();
    await expect(other.getByText('Does not know')).toBeVisible();
    await looksRight(other, 'operation-file');
    await other.getByRole('button', { name: 'I have looked after it' }).click();
    await other.getByLabel('What did you do?').fill('Example: called her');
    await other.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(other)).toBeVisible();
    await expect(other.getByText('Example: called her').first()).toBeVisible();
    await other.getByRole('button', { name: 'Another time' }).click();
    await other.getByLabel(/^Time it begins/).fill('12:30');
    await other.getByRole('button', { name: 'Change the time' }).click();
    await expect(done(other)).toBeVisible();
    await expect(other.getByText('This person has not said yet that they are clear')).toBeVisible();

    await other.goto('/centre/operations/sheets');
    await expect(other.getByRole('heading', { name: '2 of 2 can be used' })).toBeVisible();
    await looksRight(other, 'operation-sheets');
    await other.getByRole('button', { name: 'New version of Example: operation at the eye' }).click();
    await other.getByLabel('Hours before').first().fill('6');
    await looksRight(other, 'operation-write');
    await other.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(done(other)).toBeVisible();
    await expect(other.getByText('You wrote it. Another doctor has to read and sign it.')).toBeVisible();

    // The time is new, so the patient has to read it again.
    await page.goto('/me/stay/operation');
    await expect(page.getByText('03:30')).toBeVisible();
    await expect(page.getByRole('button', { name: 'I know until when I may eat and drink' })).toBeVisible();
});
