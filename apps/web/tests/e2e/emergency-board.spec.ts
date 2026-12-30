import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

async function come(page: Page, phone: string, place: string) {
    await signIn(page, phone);
    const door = page.getByRole('button', { name: new RegExp(place) });
    await door.click();
    await setUpSecondStep(page);
    await door.click();
}

test('the emergency board: a colour, a bay, a doctor, and the screen on the wall', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, nurse, doctor] = [number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--first-hour=${nurse}`, `--first-hour-doctor=${doctor}`, '--emergency-board']);

    await come(page, nurse, centre);
    await page.goto('/centre/first-hour');
    await page.getByRole('button', { name: 'Board with colours and bays' }).click();
    await expect(page.getByRole('heading', { name: 'One patient has no colour' })).toBeVisible();
    await expect(page.getByText('Name known since')).toBeVisible();
    await looksRight(page, 'board-all');

    const card = page.getByRole('listitem').filter({ hasText: 'a deep cut in the hand' });
    await card.getByRole('button', { name: /^Give a colour/ }).click();
    await card.getByRole('button', { name: 'Give this colour' }).click();
    await expect(card.getByText('Choose a colour.')).toBeVisible();
    await card.getByRole('button', { name: /^Colour 3, Example three/ }).click();
    await looksRight(page, 'board-colour');
    await card.getByRole('button', { name: 'Give this colour' }).click();
    await expect(done(page)).toContainText('The colour is given');

    // A bay is ready only when somebody says so. Then the patient moves in.
    await page.getByRole('button', { name: 'Ready again: Bay 4' }).click();
    await expect(done(page)).toContainText('Ready');
    await card.getByRole('button', { name: /^Move/ }).click();
    await card.getByRole('button', { name: /^Bay 4 free/ }).click();
    await expect(done(page)).toContainText('Moved');
    await card.getByRole('button', { name: /^A doctor is there/ }).click();
    await card.getByLabel('Which doctor is with the patient now?').fill('Dr Ayesha Khan');
    await card.getByRole('button', { name: 'The doctor is there' }).click();
    await expect(done(page)).toContainText('A doctor is there');
    await expect(card.getByText(/^A doctor is there since .*Dr Ayesha Khan/)).toBeVisible();

    // Two people without a name.
    await page.getByRole('button', { name: 'Somebody has come' }).click();
    await page.getByLabel(/^Why does the person come/).fill('Made-up example: does not answer');
    await page.getByRole('button', { name: 'By car' }).click();
    await page.getByRole('button', { name: 'Start the clock' }).click();
    await page.getByRole('button', { name: 'Board', exact: true }).click();
    await expect(page.getByText(/3 people without a name are here/)).toBeVisible();
    await page.getByRole('button', { name: /^Band: number \d+, Unknown person/ }).click();
    await expect(page.getByText('Unknown person', { exact: true })).toBeVisible();
    await looksRight(page, 'board-band');
    await page.goto('/centre/emergency-board/wall');
    await expect(page.getByRole('heading', { name: 'One patient has no colour' })).toBeVisible();
    await expect(page.getByText('Yusuf')).toHaveCount(0);
    await looksRight(page, 'board-wall');

    const other = await (await browser.newContext()).newPage();
    await come(other, doctor, centre);
    await other.goto('/centre/emergency-board/setup');
    await expect(other.getByRole('heading', { name: 'Your colours are signed' })).toBeVisible();
    await other.getByLabel(/^Name of the place/).fill('Bay 5');
    await other.getByRole('button', { name: 'Add the place' }).click();
    await expect(done(other)).toContainText('Added');
    await looksRight(other, 'board-setup');
    await other.getByRole('button', { name: 'Write a new version' }).click();
    await other.getByRole('button', { name: 'Down: place 1' }).click();
    await other.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(done(other)).toContainText('Saved for the signature');
    await expect(other.getByText('You wrote it. Another doctor has to read and sign it.')).toBeVisible();
});
