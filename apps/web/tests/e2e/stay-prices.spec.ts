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

test('one person writes a price list, another one says yes, and an estimate is made with it', async ({ page, browser }) => {
    test.setTimeout(200_000);
    const [owner, desk] = [number(), number()];
    const centre = `Hillside ${desk.slice(5)}`;
    artisan('demo:centre', owner, centre, `--beds=${desk}`, '--coming=');
    artisan('tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => App\\Centres\\StaffMember::query()->get()->first(fn ($m) => $m->name === 'Zodwa Mthembu')->update(['roles' => ['practice-manager']]));`);
    await come(page, desk, centre);
    await page.goto('/centre/beds/coming');
    await page.getByRole('button', { name: 'Prices of a stay' }).click();
    await expect(page.getByRole('heading', { name: '1 list waits for a yes' })).toBeVisible();
    await looksRight(page, 'stay-prices');
    await page.getByRole('button', { name: 'A new list' }).click();
    await page.getByRole('button', { name: 'A medical aid', exact: true }).click();
    await page.getByRole('button', { name: 'Make the list' }).click();
    await expect(page.getByText('Choose the first day.')).toBeVisible();
    await page.getByLabel(/^Medical aid/).fill('Test Aid Careful');
    await page.getByLabel('First day').fill(new Date(Date.now() + 86_400_000 * 2).toISOString().slice(0, 10));
    await page.getByRole('button', { name: 'Make the list' }).click();
    await expect(done(page)).toContainText('The list is there');
    await page.getByLabel(/^Night in Ward A/).fill('1900');
    await expect(page.getByRole('button', { name: 'Ask for a yes' })).toBeDisabled();
    await page.getByRole('button', { name: 'Save the prices' }).click();
    await expect(done(page)).toContainText('The prices are saved');
    await page.getByLabel('Lines').fill('Minute in the theatre\t95\nA scan\t1500\tonce');
    await page.getByRole('button', { name: 'Take these prices' }).click();
    await expect(done(page)).toContainText('2 prices are taken');
    await expect(page.getByLabel(/^A scan/)).toHaveValue('1500');
    await looksRight(page, 'price-list');
    await page.getByRole('button', { name: 'Ask for a yes' }).click();
    await expect(page.getByText('Somebody else has to say yes.')).toBeVisible();

    const other = await someone(browser);
    await come(other, owner, centre);
    await other.goto('/centre/beds/prices');
    await other.getByRole('button', { name: 'Open: Test Aid Careful, Waits for a yes' }).click();
    await other.getByRole('button', { name: 'Yes, these prices are right' }).click();
    await expect(done(other)).toContainText('The list is agreed');
    await expect(other.getByText('Nobody can change this list.')).toBeVisible();

    // Farouk pays himself: the list fits, and the sum stands there at once.
    await page.goto('/centre/beds/coming');
    await page.getByRole('button', { name: 'Open: Farouk Davids' }).click();
    await page.getByRole('button', { name: 'Count it from our prices' }).click();
    await expect(page.getByLabel(/^Night in Ward A/)).toHaveValue('3');
    await page.getByLabel(/^Minute in the theatre/).fill('30');
    await expect(page.getByLabel('Patient pays at most')).toHaveValue('9000');
    await looksRight(page, 'estimate');
    await page.getByRole('button', { name: 'Send it to the patient' }).click();
    await expect(done(page)).toContainText('The patient can see it now');
    await page.getByText('How it was counted').click();
    await expect(page.getByText(/^Night in Ward A, 3 ×/)).toBeVisible();
});
