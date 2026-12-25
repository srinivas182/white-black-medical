import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const enter = async (page: Page, phone: string, name: string) => {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(name) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(name) }).click();
};
const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

test('an order goes to a branch, moves on, is late, and HQ finds another vendor that the centre chooses', async ({ page, browser }) => {
    test.setTimeout(420_000);
    const [owner, seller, manager, rival, mover] = [number(), number(), number(), number(), number()];
    const [centre, shop] = [`Late ${owner.slice(4)}`, `Ubuntu ${seller.slice(3)}`];
    artisan('demo:shop', seller, shop, `--branches=${manager}`);
    artisan('demo:shop', rival, `Khanya ${rival.slice(3)}`);
    artisan('demo:centre', owner, centre);
    artisan('hq:add', mover, 'Ayanda Zulu', 'hq-order-and-delivery-manager');

    await enter(page, owner, centre);
    await menu(page, 'Store');
    await page.getByLabel('Name, brand or use').fill(`gloves ${shop.slice(-7)}`);
    await page.getByRole('button', { name: 'Find', exact: true }).click();
    await page.getByRole('button', { name: /^Nitrile gloves, powder free, R/ }).filter({ hasText: shop }).click();
    await page.getByRole('button', { name: 'Put in the basket' }).click();
    await page.getByRole('button', { name: 'Basket (1)' }).click();
    await page.getByLabel('Where does it go?').fill('12 Vilakazi Street, Soweto');
    await page.getByRole('button', { name: 'Go on to pay' }).click();
    await page.getByRole('radio', { name: /^Bank transfer later/ }).check();
    await page.getByRole('button', { name: 'Yes, order for R115' }).click();
    await expect(done(page)).toContainText('The order is out');
    await page.getByRole('button', { name: /^Order \d+/ }).click();
    await page.waitForURL(/orders\/[0-9a-f-]{36}/);
    const order = page.url();

    // The people of the branch see their shelf and their orders, nothing else.
    const branch = await someone(browser);
    await enter(branch, manager, shop);
    await expect(branch.getByRole('heading', { name: '1 order needs your yes' })).toBeVisible();
    await expect(branch.getByRole('navigation').getByRole('button', { name: 'Team' })).toHaveCount(0);
    await branch.getByRole('button', { name: 'Add goods' }).click();
    await branch.getByRole('button', { name: 'Put it on the shelf' }).click();
    await expect(branch.getByText('Choose the product.')).toBeVisible();
    await branch.getByLabel('Product', { exact: true }).selectOption({ label: 'Digital thermometer, fast' });
    await branch.getByLabel('How many?').fill('12');
    await branch.getByLabel(/^Batch \(/).fill('TH-60');
    await branch.getByRole('button', { name: 'Put it on the shelf' }).click();
    await expect(done(branch)).toContainText('It is on the shelf');
    await branch.getByRole('button', { name: 'Count batch GL-2207 of Nitrile gloves, powder free' }).click();
    await branch.getByLabel('I counted').fill('12');
    await branch.getByLabel('Why is it different?').fill('2 boxes are wet');
    await looksRight(branch, 'branch-shelf');
    await branch.getByRole('button', { name: 'Save the count' }).click();
    await expect(done(branch)).toContainText('Counted');
    await branch.getByRole('button', { name: 'Open the orders' }).click();
    await branch.getByRole('button', { name: 'Open the first one' }).click();
    await looksRight(branch, 'branch-order');
    await branch.getByRole('button', { name: 'This branch cannot' }).click();
    await branch.getByLabel('Why can this branch not?').fill('Our driver is ill');
    await branch.getByRole('button', { name: 'Pass it on' }).click();
    await expect(done(branch)).toContainText('Passed on');
    await expect(branch.getByRole('heading', { name: 'Everything is done' })).toBeVisible();
    await branch.close();

    const head = await someone(browser);
    await enter(head, seller, shop);
    await menu(head, 'Branches');
    await expect(head.getByRole('heading', { name: 'Every order has a branch' })).toBeVisible();
    await head.getByRole('button', { name: '2 working hours' }).click();
    await head.getByRole('button', { name: 'Save the time' }).click();
    await expect(done(head)).toContainText('Saved');
    await looksRight(head, 'branches');
    await menu(head, 'Orders');
    await head.getByRole('button', { name: 'Open the first one' }).click();
    await expect(head.getByRole('heading', { name: 'With Durban warehouse' })).toBeVisible();
    await expect(head.getByText('Our driver is ill')).toBeVisible();
    await looksRight(head, 'branch-choose');
    await head.close();

    // Three days later nobody has answered.
    artisan('tinker', '--execute', `App\\Buying\\Order::query()->whereKey('${order.split('/').at(-1)}')->update(['answer_by' => now()->subDays(3), 'branch_by' => now()->subDays(4)]);`);
    const hq = await someone(browser);
    await signIn(hq, mover);
    await hq.getByRole('button', { name: /HQ/ }).click();
    await setUpSecondStep(hq);
    await hq.getByRole('button', { name: /HQ/ }).click();
    await menu(hq, 'Late orders');
    await expect(hq.getByRole('heading', { name: /^\d+ orders? (is|are) late$/ })).toBeVisible();
    await looksRight(hq, 'late-list');
    await hq.goto(`/hq/late/${order.split('/').at(-1)}`);
    await expect(hq.getByRole('heading', { name: 'Another branch of the same vendor' })).toBeVisible();
    await hq.getByLabel('Your words').fill('We called them. Nobody picks up.');
    await hq.getByRole('button', { name: 'Send to both' }).click();
    await expect(done(hq)).toContainText('Written');
    // Other tests leave shops with the same price, so the first of the list is taken.
    const first = hq.getByRole('button', { name: /^Offer / }).first();
    const other = ((await first.getAttribute('aria-label')) ?? '').replace('Offer ', '');
    await first.click();
    await hq.getByRole('button', { name: 'Send the offer to the centre' }).click();
    await expect(hq.getByText('Say in one or two sentences why this fits.', { exact: false })).toBeVisible();
    await hq.getByLabel(/^Why does this fit/).fill('The same gloves, there in two days');
    await looksRight(hq, 'late-order');
    await hq.getByRole('button', { name: 'Send the offer to the centre' }).click();
    await expect(done(hq)).toContainText('The centre has the offer');
    await hq.close();

    await page.goto(order);
    await expect(page.getByRole('heading', { name: `${other} can deliver it` })).toBeVisible();
    await expect(page.getByText('We called them. Nobody picks up.', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: 'Yes, buy there for R115' }).click();
    await expect(page.getByText('Choose how you pay the new vendor.')).toBeVisible();
    await page.getByRole('button', { name: /^When it arrives/ }).click();
    await looksRight(page, 'late-offer');
    await page.getByRole('button', { name: 'Yes, buy there for R115' }).click();
    await expect(done(page)).toContainText('The new order is out');
    await page.getByRole('button', { name: /^In place of order/ }).click();
    await expect(page.getByRole('heading', { name: 'Cancelled', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: /^Now order \d+ brings it/ })).toBeVisible();
});
