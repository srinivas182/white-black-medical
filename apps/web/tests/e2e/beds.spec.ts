import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('a doctor asks for a bed, the bed manager gives one, and the patient goes home again', async ({ page, browser }) => {
    test.setTimeout(180_000);
    const [doctor, manager] = [number(), number()];
    const centre = `Hillside ${doctor.slice(5)}`;
    artisan('demo:centre', doctor, centre, `--beds=${manager}`);

    await come(page, doctor, centre);
    await menu(page, 'Beds');
    await expect(page.getByRole('heading', { name: '1 person waits for a bed' })).toBeVisible();
    await page.getByRole('button', { name: 'Ask for a bed' }).first().click();
    await looksRight(page, 'beds-ask');
    const who = page.getByRole('group', { name: 'Who has to stay?' }).getByRole('button').first();
    const name = (await who.locator('b, span').first().innerText()).split('\n')[0]!.trim();
    await page.getByRole('button', { name: 'Ask for a bed', exact: true }).last().click();
    await expect(page.getByText('Choose the patient.')).toBeVisible();
    await who.click();
    await page.getByLabel(/^Why does this person have to stay/).fill('Made-up reason for a test');
    await page.getByRole('button', { name: 'Ward B', exact: true }).click();
    await page.getByRole('button', { name: `Ask for a bed for ${name}` }).click();
    await expect(done(page)).toContainText('A bed is asked for');
    const address = page.url();

    const other = await someone(browser);
    await come(other, manager, centre);
    await other.goto('/centre/beds');
    await expect(other.getByRole('heading', { name: '2 people wait for a bed' })).toBeVisible();
    // Nobody who looks over a shoulder reads a name.
    await expect(other.getByText(name)).toHaveCount(0);
    await looksRight(other, 'beds');
    await other.getByRole('button', { name: 'Show names' }).click();
    await expect(other.getByText(name).first()).toBeVisible();
    await other.getByRole('button', { name: 'Hide names' }).click();
    await expect(other.getByText(name)).toHaveCount(0);
    await other.getByRole('button', { name: 'Bed 6: to clean' }).first().click();
    await other.getByRole('button', { name: 'It can be used' }).click();
    await expect(done(other)).toContainText('Bed 6: free');

    await other.goto(new URL(address).pathname);
    await other.getByRole('button', { name: 'Give this bed' }).click();
    await expect(other.getByText('Choose a bed.')).toBeVisible();
    await other.getByRole('button', { name: 'Ward B, bed: 4' }).click();
    await other.getByRole('button', { name: 'Give this bed' }).click();
    await expect(done(other)).toContainText('Ward B, bed 4');
    await other.getByRole('button', { name: 'Another bed' }).click();
    await other.getByRole('button', { name: 'Ward A, bed: 6' }).click();
    await other.getByLabel(/^Why does this person move/).fill('Nearer to the desk');
    await other.getByRole('button', { name: 'Move', exact: true }).click();
    await expect(done(other)).toContainText('Ward A, bed 6');
    await looksRight(other, 'stay');

    await page.reload();
    await page.getByRole('button', { name: 'This patient may go' }).click();
    await expect(done(page)).toContainText('This patient may go');
    await other.reload();
    await other.getByRole('button', { name: 'The stay ends' }).click();
    await other.getByRole('button', { name: 'The stay ends now' }).click();
    await expect(done(other)).toContainText('It is written down');
    await expect(other.getByText('Has gone')).toBeVisible();

    await other.goto('/centre/beds/plan');
    await expect(other.getByRole('heading', { name: /still open$/ })).toBeVisible();
    await other.getByRole('button', { name: 'The next week' }).click();
    // The form belongs to a day, so it closes when another week comes. Wait for that week first.
    await expect(other.getByText('Today', { exact: true })).toHaveCount(0);
    await other.getByRole('button', { name: 'Plan somebody: Wednesday, Night' }).click();
    await other.getByLabel('Who works?').selectOption({ label: 'Kabelo Sithole' });
    await other.getByRole('button', { name: 'Plan', exact: true }).click();
    await expect(done(other)).toContainText('Planned');
    await looksRight(other, 'beds-plan');

    await other.goto('/centre/beds/setup');
    await other.getByRole('button', { name: 'Add a ward' }).click();
    await other.getByLabel('Name of the ward').fill('Children');
    await other.getByRole('button', { name: 'Save the ward' }).click();
    await expect(done(other)).toContainText('The ward is there');
    await other.getByRole('button', { name: 'Add beds to Children' }).click();
    await expect(other.getByText('Write the names of the beds', { exact: false })).toBeVisible();
    const box = other.locator('section').filter({ has: other.getByRole('heading', { name: 'Children', exact: true }) });
    await box.getByRole('textbox', { name: /^Add beds/ }).fill('1-3, Cot');
    await other.getByRole('button', { name: 'Add beds to Children' }).click();
    await expect(done(other)).toContainText('4 beds are there');
    await looksRight(other, 'beds-setup');
});
