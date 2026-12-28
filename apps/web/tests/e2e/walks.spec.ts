import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { boxes, done, looksRight, number, setUpSecondStep, signIn } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name }).click();
async function inside(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await expect(page.getByRole('navigation').first()).toBeVisible();
}
const inDays = (n: number) => new Date(Date.now() + n * 86_400_000).toISOString().slice(0, 10);

test('a quality lead walks with photos, looks at repairs, and keeps policies, risks and the folder', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, lead] = [number(), number()];
    const centre = `Checks ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--quality=${lead}`, '--checks']);
    await inside(page, lead, centre);
    await page.goto('/centre/quality');
    await expect(page.getByTestId('loose')).not.toHaveCount(0);
    await looksRight(page, 'checks-quality');

    // Is it really repaired?
    await press(page, 'Not yet: Ground floor: keep the way out free');
    await page.getByLabel('What is still missing?').fill('One chair is back');
    await press(page, 'Send it back');
    await expect(done(page)).toContainText('Back on the list');

    // A walk: it survives when the page is closed, and a photo needs a look.
    await page.getByRole('button', { name: /^Way out and store room/ }).click();
    await page.getByLabel('Room or place').fill('Cellar');
    const lines = page.getByRole('group', { name: /./ }).filter({ has: page.getByRole('button', { name: 'Not here' }) });
    await expect(lines).toHaveCount(6);
    for (let i = 0; i < 6; i++) await lines.nth(i).getByRole('button', { name: i === 3 ? 'No' : 'Yes', exact: true }).click();
    await page.reload();
    await expect(page.getByText('6 of 6 answered')).toBeVisible();
    await expect(page.getByLabel('Room or place')).toHaveValue('Cellar');
    await page.getByLabel('What is wrong: Boxes stand off the floor').fill('Two boxes in the corner');
    await page.getByLabel('Photo file: Boxes stand off the floor').setInputFiles(boxes(test.info().outputPath('cellar.jpg')));
    await expect(page.getByAltText('Your photo: Boxes stand off the floor')).toBeVisible();
    await press(page, 'Save the walk');
    await expect(page.getByText(/^Look at each photo: no person/)).toBeVisible();
    await looksRight(page, 'checks-walk');
    await page.getByLabel(/^I looked at the photos/).check();
    await press(page, 'Save the walk');
    await expect(done(page)).toContainText('5 of 6 are fine');
    const round = page.getByTestId('round').first();
    await expect(round.getByAltText('Photo: Boxes stand off the floor')).toBeVisible();
    await round.getByRole('button', { name: /^Give a task for Cellar/ }).click();
    await round.getByLabel('Who does it?').selectOption({ label: 'Thandi Radebe' });
    await round.getByLabel('Until').fill(inDays(5));
    await round.getByLabel('Only done with a photo').check();
    await round.getByRole('button', { name: 'Give the task' }).click();
    await expect(done(page)).toContainText('The task is given');
    await round.getByRole('button', { name: /^Erase the photo/ }).click();
    await round.getByLabel('Why does it have to go?').fill('A name is on the box');
    await round.getByRole('button', { name: 'Erase the photo', exact: true }).click();
    await expect(done(page)).toContainText('The photo is erased');
    await expect(round.getByText(/^A photo was taken away: A name is on the box/)).toBeVisible();

    // An own list, pasted
    await page.goto('/centre/quality/lists/new');
    await page.getByLabel('Name').fill('Kitchen');
    await press(page, 'Paste a list');
    await page.getByLabel(/^Your own list/).fill('1. The fridge is clean\n2. The bin is closed');
    await press(page, 'Make lines of it');
    await expect(page.getByLabel('Line 2', { exact: true })).toHaveValue('The bin is closed');
    await press(page, 'Save the list');
    await expect(done(page)).toBeVisible();

    // Policies
    await page.goto('/centre/checks/policies');
    await looksRight(page, 'checks-policies');
    await press(page, 'Remind who has not read');
    await press(page, 'Send it');
    await expect(done(page)).toContainText('asked');
    await page.getByRole('button', { name: 'Open Example: clean hands' }).filter({ visible: true }).click();
    await expect(page.getByText('You wrote it. Somebody else has to read and approve it.')).toBeVisible();
    await looksRight(page, 'checks-policy');

    // The owner is the second person.
    const second = await (await browser.newContext({ viewport: page.viewportSize() })).newPage();
    await inside(second, owner, centre);
    await second.goto(page.url());
    await second.getByLabel(/^Counts until/).fill(inDays(700));
    await second.getByLabel('I have read all of it, and it is how we work').check();
    await second.getByRole('button', { name: 'Approve it' }).click();
    await expect(done(second)).toContainText('Version 2 counts now');
    // Who approves it has read it.
    await expect(second.getByText(/^You read it, /)).toBeVisible();
    await second.close();

    // Risks
    await page.goto('/centre/checks/risks');
    await looksRight(page, 'checks-risks');
    await page.getByRole('button', { name: '2 risks: Sometimes, Serious' }).click();
    await expect(page.getByTestId('risk')).toHaveCount(2);
    await press(page, 'Show all');
    await press(page, 'New risk');
    await page.getByLabel(/^What can go wrong/).fill('The lift stops with somebody inside');
    await press(page, 'How likely: Rarely');
    await press(page, 'How bad: Very serious');
    await expect(page.getByText('Middle, 3 of 9').first()).toBeVisible();
    await page.getByLabel('What do we do about it?').fill('The number of the lift company hangs inside');
    await page.getByLabel('Who watches it?').selectOption({ label: 'Thandi Radebe' });
    await press(page, 'Look again: In half a year');
    await press(page, 'Put it on the list');
    await expect(done(page)).toContainText('On the list');

    // The folder
    await page.goto('/centre/checks/folder');
    await expect(page.getByRole('heading', { name: 'Checks and policies' })).toBeVisible();
    await expect(page.getByAltText(/^After: Ground floor: put up a shelf/)).toBeVisible();
    await expect(page.getByText(/It is no certificate/)).toBeVisible();
    await looksRight(page, 'checks-folder');
});
