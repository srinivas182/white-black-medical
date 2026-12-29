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

test('somebody cleans a bed, and the board of the bed manager sees it without a tap', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [manager, cleaner] = [number(), number()];
    const centre = `Hillside ${manager.slice(5)}`;
    artisan('demo:centre', number(), centre, `--beds=${manager}`, '--coming=', `--cleans=${cleaner}`);
    await come(page, cleaner, centre);
    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Clean 2 beds' }).click();
    await expect(page.getByRole('heading', { name: '2 beds wait for you' })).toBeVisible();
    await page.getByRole('button', { name: /^I clean it now/ }).first().click();
    await expect(done(page)).toContainText('is yours');
    await looksRight(page, 'clean');

    const desk = await someone(browser);
    await come(desk, manager, centre);
    await desk.goto('/centre/beds');
    await expect(desk.getByText('Being cleaned')).toBeVisible();
    await expect(desk.getByRole('button', { name: /: to clean$/ })).toHaveCount(2);
    await looksRight(desk, 'bed-board');
    // What somebody types stays, also when news comes.
    await desk.getByRole('button', { name: 'Bed 1: free' }).or(desk.getByRole('button', { name: /^Bed \d+: free$/ })).first().click();
    await desk.getByRole('button', { name: 'Broken', exact: true }).click();
    await desk.getByLabel('What is broken?').fill('The lamp over');
    await page.getByRole('button', { name: /^It is clean/ }).first().click();
    await expect(done(page)).toContainText('free');
    await expect(desk.getByRole('button', { name: /: to clean$/ })).toHaveCount(1, { timeout: 30_000 });
    await expect(desk.getByLabel('What is broken?')).toHaveValue('The lamp over');

    // Without internet the page does not look alive.
    await desk.context().setOffline(true);
    await expect(desk.getByText(/Nothing new comes in/)).toBeVisible({ timeout: 90_000 });
    await desk.context().setOffline(false);
    await expect(desk.getByText(/Nothing new comes in/)).toBeHidden({ timeout: 40_000 });
    await desk.context().close();
});

test('the bed manager writes what beds have, finds one that fits, and holds another', async ({ page }) => {
    test.setTimeout(200_000);
    const manager = number();
    const centre = `Hillside ${manager.slice(5)}`;
    artisan('demo:centre', number(), centre, `--beds=${manager}`, '--coming=', '--cleans=');
    await come(page, manager, centre);
    await page.goto('/centre/beds/setup');
    await page.getByLabel('A new word').fill('Window');
    await page.getByRole('button', { name: 'Add it' }).click();
    await expect(done(page)).toContainText('It is on the list');
    await page.getByRole('button', { name: 'Window', exact: true }).click();
    await page.getByRole('checkbox', { name: 'Ward A, bed 3' }).click();
    await page.getByRole('checkbox', { name: 'Ward A, bed 7' }).click();
    await looksRight(page, 'bed-words');
    await page.getByRole('button', { name: 'Save these beds' }).click();
    await expect(done(page)).toContainText('2 beds have it');

    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Window', exact: true }).click();
    await expect(page.getByRole('button', { name: /^Bed \d+: / })).toHaveCount(2);
    await page.getByRole('button', { name: /^Give a bed: stay/ }).first().click();
    const fits = page.getByRole('region', { name: 'Fits', exact: true });
    await expect(fits.getByRole('button')).toHaveCount(1);
    await expect(fits.getByRole('button', { name: 'Ward A, bed 7' })).toBeVisible();
    await looksRight(page, 'bed-find');
    // A bed that is held needs a reason.
    await page.getByRole('checkbox', { name: 'Oxygen' }).click();
    await expect(page.getByRole('checkbox', { name: 'Oxygen' })).not.toBeChecked();
    const more = page.getByRole('button', { name: /^Show all/ }).first();
    if (await more.isVisible()) await more.click();
    await page.getByRole('button', { name: /^Ward B, bed 5\. .*Held for/ }).click();
    await expect(page.getByRole('button', { name: 'Give Ward B, bed 5' })).toBeInViewport();
    if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/bed-chosen-${test.info().project.name}.png` });
    await page.getByRole('button', { name: 'Give Ward B, bed 5' }).click();
    await expect(page.getByRole('alert').first()).toContainText('This bed is held for somebody else');
    await page.getByRole('button', { name: /^Ward A, bed 7/ }).click();
    await page.getByRole('button', { name: 'Give Ward A, bed 7' }).click();
    await expect(done(page)).toContainText('Ward A, bed 7');
    await page.getByLabel('Day', { exact: true }).fill(new Date(Date.now() + 3 * 86_400_000).toISOString().slice(0, 10));
    await page.getByRole('button', { name: 'Save the day' }).click();
    await expect(done(page)).toContainText('Written down');

    await page.goto('/centre/beds/coming');
    await page.getByRole('button', { name: /^Open: Miriam Goldberg/ }).click();
    await page.getByRole('button', { name: /^Hold a/ }).click();
    await page.getByRole('button', { name: /^Mothers, bed \d/ }).first().click();
    await page.getByRole('button', { name: 'From now on', exact: true }).click();
    await looksRight(page, 'bed-hold');
    await page.getByRole('button', { name: 'Hold this bed' }).click();
    await expect(done(page)).toContainText('is held');
});
