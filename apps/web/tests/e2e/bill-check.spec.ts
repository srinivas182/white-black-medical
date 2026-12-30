import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('every bill beside the old one: paste it, find the price behind it, repair it with two people, write it again', async ({ page }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', '--coming=', '--stay-bill=', '--bill-check']);
    await come(page, owner, centre);
    await page.goto('/centre/stay-bills');
    await page.getByRole('button', { name: 'Compare with the old system' }).click();
    await expect(page.getByRole('heading', { name: 'One price is behind the differences' })).toBeVisible();
    await expect(page.getByText(/^On 3 bills, together/)).toBeVisible();
    await looksRight(page, 'check-board');

    // A repair that a colleague asked for. The price is typed from the paper, and not shown here.
    await expect(page.getByText('The new price is not shown to you.', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: 'Look at the paper: Night in Ward B' }).click();
    await page.getByLabel(/^Type the price from the paper/).fill('3000');
    await page.getByRole('button', { name: 'Yes, it is right' }).click();
    await expect(page.getByText('This is not the price that was asked for. Look at the paper together.')).toBeVisible();
    await page.getByLabel(/^Type the price from the paper/).fill('3200');
    await page.getByRole('button', { name: 'Yes, it is right' }).click();
    await expect(done(page)).toContainText('The price is repaired');

    // The other one: my own repair needs somebody else.
    await page.getByRole('button', { name: 'The price here is wrong: Night in Ward A' }).click();
    await page.getByLabel(/^The right price/).fill('2150,50');
    await page.getByRole('button', { name: 'Ask a second person' }).click();
    await expect(page.getByText('Write where the right price stands, 3 to 300 letters.')).toBeVisible();
    await page.getByLabel(/^Where does it stand\?/).fill('Agreement of September, page 2');
    await looksRight(page, 'check-repair');
    await page.getByRole('button', { name: 'Ask a second person' }).click();
    await expect(done(page)).toContainText('A second person has to say yes');
    await expect(page.getByText('Somebody else has to say yes to your own repair.')).toBeVisible();

    // An old bill, copied from the other system.
    await page.getByRole('button', { name: /^Type the old bill: Zodwa Cele/ }).click();
    await expect(page.getByRole('heading', { name: 'Type the bill of the old system' })).toBeVisible();
    await page.getByLabel(/^Copy it from the old system/).fill('Description\tQty\tAmount\nNIGHT IN WARD A\t1\tR 2 150.50\nTELEPHONE CARD\t1\t45.00');
    await page.getByRole('button', { name: 'Fill in the lines' }).click();
    await expect(page.getByText('1 row without an amount left out', { exact: false })).toBeVisible();
    await expect(page.getByText('One name is new.')).toBeVisible();
    await page.getByLabel(/^Total on the old bill/).fill('2159,50');
    await looksRight(page, 'check-paste');
    await page.getByRole('button', { name: 'Compare them' }).click();
    await expect(page.getByText('Choose what it is here.', { exact: true })).toBeVisible();
    await page.getByLabel('What is it here? Line 2').selectOption('none');
    await page.getByRole('button', { name: 'Compare them' }).click();
    await expect(page.getByText(/^The lines together are/)).toBeVisible();
    await page.getByLabel(/^Total on the old bill/).fill('2195,50');
    await page.getByRole('button', { name: 'Compare them' }).click();
    await expect(done(page)).toContainText('The old bill is written down');
    await expect(page.getByRole('heading', { name: '2 lines are different' })).toBeVisible();
    await page.getByRole('button', { name: 'Say why: TELEPHONE CARD' }).click();
    await page.getByRole('button', { name: 'TELEPHONE CARD: The old system is wrong' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Write in a few words how you know it.')).toBeVisible();
    await page.getByLabel(/^In a few words/).fill('There are no telephones at the beds');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await expect(page.getByRole('heading', { name: 'One line is different' })).toBeVisible();
    await page.getByRole('button', { name: 'Try our amounts' }).click();
    await expect(page.getByText('Adds up', { exact: true })).toHaveCount(3);
    await looksRight(page, 'check-two');

    // Finance says yes, and one tap writes the draft again.
    execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => app(App\\BillCheck\\CheckDesk::class)->yes(App\\BillCheck\\PriceFix::query()->where('state', 'asks')->sole()->id, 215050, App\\Centres\\StaffMember::query()->get()->firstWhere('name', 'Bella Mokoena')));`]);
    await page.reload();
    await page.getByRole('button', { name: 'Write the bill again' }).click();
    await expect(done(page)).toContainText('Written again with the repaired prices');
    await expect(page.getByRole('heading', { name: 'Different, and clear why' })).toBeVisible();
    await looksRight(page, 'check-clear');
    await page.getByRole('button', { name: 'All bills' }).click();
    await page.getByRole('button', { name: /^Open both bills: Peter Naidoo/ }).click();
    await page.getByRole('button', { name: 'Write the bill again' }).click();
    await expect(page.getByRole('heading', { name: 'The same to the cent' })).toBeVisible();
});
