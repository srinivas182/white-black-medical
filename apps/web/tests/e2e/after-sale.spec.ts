import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
const enter = async (page: Page, phone: string, name: string) => {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(name) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(name) }).click();
};
/** A centre and a vendor that know each other. */
function pair() {
    const [owner, seller, manager, crew] = [number(), number(), number(), number()];
    const [centre, shop] = [`After ${owner.slice(4)}`, `Supply ${seller.slice(4)}`];
    artisan('demo:centre', owner, centre);
    artisan('demo:shop', seller, shop, `--branches=${manager}`, `--crew=${crew}`, `--centre=${owner}`, '--after');
    return { owner, seller, centre, shop };
}

test('a centre keeps its machines: stop one, say yes to a price, add one, and read the report', async ({ page }) => {
    test.setTimeout(240_000);
    const { owner, centre } = pair();
    await enter(page, owner, centre);
    await menu(page, 'Machines');
    await expect(page.getByRole('heading', { name: 'A price for Heart monitor with paper' })).toBeVisible();
    await looksRight(page, 'after-machines');
    await page.getByRole('button', { name: 'Open it', exact: true }).click();
    await expect(page.getByText('The way, one hour, new cable and paper')).toBeVisible();
    await looksRight(page, 'after-machine-price');
    await page.getByRole('button', { name: /^Yes, for R1.450/ }).click();
    await expect(done(page)).toContainText('You said yes');

    await page.getByRole('button', { name: 'Stop it now' }).click();
    await page.getByRole('button', { name: 'Take it out of use' }).click();
    await expect(page.getByText('Choose why.')).toBeVisible();
    await page.getByRole('button', { name: 'It shows wrong numbers' }).click();
    await looksRight(page, 'after-machine-stop');
    await page.getByRole('button', { name: 'Take it out of use' }).click();
    await expect(done(page)).toContainText('Nobody may use it now');
    await page.getByRole('button', { name: 'It is safe again' }).click();
    await page.getByLabel('Why is it safe again?').fill('The paper was put in the wrong way');
    await page.getByRole('button', { name: 'Use it again' }).click();
    await expect(done(page)).toContainText('It is in use again');

    // The one with a repair, a code for the technician and a loan machine
    await page.getByRole('button', { name: 'Machines', exact: true }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'Open Steriliser 23 litres, VS-5530' }).filter({ visible: true }).click();
    await expect(page.getByTestId('door-code')).toHaveCount(2);
    await expect(page.getByRole('heading', { name: 'Loan machine: Steriliser 12 litres' })).toBeVisible();
    await looksRight(page, 'after-machine');
    await page.getByRole('button', { name: /^Open report/ }).first().click();
    await expect(page.getByRole('heading', { name: 'Service: done and tested' })).toBeVisible();
    await looksRight(page, 'after-report');
    await page.getByRole('button', { name: 'Back' }).click();

    await page.getByRole('button', { name: 'Machines', exact: true }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'Add one' }).click();
    await page.getByRole('button', { name: 'Put it on the list' }).click();
    await expect(page.getByText('Type what it is.')).toBeVisible();
    await page.getByLabel('Name', { exact: true }).fill('Oxygen machine');
    await page.getByLabel('Serial number').fill('OX-1');
    await page.getByLabel(/^Service each/).fill('6');
    await looksRight(page, 'after-machine-form');
    await page.getByRole('button', { name: 'Put it on the list' }).click();
    await expect(done(page)).toContainText('It stands in the list');
    await page.getByRole('button', { name: 'Somebody was here' }).click();
    await page.getByLabel(/^Who\?/).fill('P. Botha, Air Care');
    await page.getByRole('button', { name: 'Yes, the technician said so' }).click();
    await looksRight(page, 'after-visit');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
});

test('a vendor answers, plans, lends, and looks at what comes back', async ({ page }) => {
    test.setTimeout(240_000);
    const { seller, shop } = pair();
    await enter(page, seller, shop);
    await menu(page, 'Service');
    await expect(page.getByRole('heading', { name: '1 centre waits for your answer' })).toBeVisible();
    await looksRight(page, 'after-service');
    await page.getByRole('button', { name: 'Free, or a price' }).click();
    await page.getByRole('button', { name: 'It costs something' }).click();
    await page.getByRole('textbox', { name: /^Price/ }).fill('850');
    await page.getByLabel('What is in the price?').fill('The way and a new alarm');
    await page.getByRole('button', { name: 'Send the price' }).click();
    await expect(done(page)).toContainText('The price is out');
    await page.getByRole('button', { name: 'Add one' }).click();
    await page.locator('#own-name').fill('Vaccine fridge, small');
    await page.locator('#own-serial').fill('LN-300');
    await page.getByLabel(/^Value now/).fill('12000');
    const branch = page.getByLabel('Branch', { exact: true });
    await branch.selectOption({ label: 'Soweto branch' });
    await page.getByRole('button', { name: 'Save' }).click();
    await expect(done(page)).toContainText('Saved');
    await page.getByRole('button', { name: 'Offer a loan machine' }).last().click();
    await page.getByLabel('Loan machine', { exact: true }).selectOption({ label: 'Vaccine fridge, small, LN-300' });
    await page.getByLabel('Comes back until').fill(new Date(Date.now() + 10 * 86_400_000).toISOString().slice(0, 10));
    await page.getByRole('button', { name: 'Offer it' }).click();
    await expect(done(page)).toContainText('Offered');

    await menu(page, 'Returns');
    await expect(page.getByRole('heading', { name: '1 thing waits for you' })).toBeVisible();
    await page.getByRole('button', { name: /^Take back from order/ }).click();
    await page.getByLabel('How does it come back?').fill('We fetch it tomorrow');
    await page.getByRole('button', { name: 'We take it back' }).click();
    await expect(done(page)).toContainText('You take it back');
    await page.getByRole('button', { name: 'Plan who fetches it' }).click();
    await looksRight(page, 'after-returns');
    await page.getByRole('button', { name: 'Save the plan' }).click();
    await expect(done(page)).toContainText('Planned');
    await page.getByRole('button', { name: 'It is here already' }).click();
    await expect(done(page)).toContainText('The goods are here');
    await page.getByRole('button', { name: 'Look at it' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Say what you found.')).toBeVisible();
    await page.getByRole('button', { name: 'It is as the centre said' }).click();
    await page.getByRole('button', { name: 'To the maker' }).click();
    await looksRight(page, 'after-look');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await page.getByRole('button', { name: 'New goods are out' }).click();
    await page.getByRole('button', { name: 'New goods are out' }).click();
    await expect(done(page)).toContainText('The centre checks it now');
});

test('a sales agent writes a price, head office agrees, and the yes of the centre makes the order', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const { owner, seller, centre, shop } = pair();
    const agent = number();
    await enter(page, seller, shop);
    await menu(page, 'Team');
    await page.getByRole('button', { name: 'Invite somebody' }).click();
    await page.getByLabel('Name', { exact: true }).fill('Pieter Botha');
    await page.getByLabel('Phone number').fill(agent);
    await page.getByRole('button', { name: 'Sales agent' }).click();
    await looksRight(page, 'after-team');
    await page.getByRole('button', { name: 'Send the invitation' }).click();
    await expect(done(page)).toContainText('Invited');

    // The agent sees prices, and nothing else of the shop.
    const field = await someone(browser);
    await signIn(field, agent);
    await field.getByRole('button', { name: new RegExp(shop) }).click();
    await setUpSecondStep(field);
    await field.getByRole('button', { name: new RegExp(shop) }).click();
    await expect(field.getByRole('heading', { name: '1 centre asks for a price' })).toBeVisible();
    await expect(field.getByRole('navigation').getByRole('button', { name: 'Orders' })).toHaveCount(0);
    await looksRight(field, 'after-agent');
    await field.getByRole('button', { name: 'Write a price' }).click();
    await field.getByLabel('Price of one').fill('99000');
    await expect(field.getByText('Head office has to say yes first.')).toBeVisible();
    await field.getByLabel(/^What else is in it/).fill('With training for two nurses');
    await looksRight(field, 'after-quote-write');
    await field.getByRole('button', { name: 'Send it to head office' }).click();
    await expect(done(field)).toContainText('Head office looks at it');
    await field.close();

    await menu(page, 'Prices');
    await expect(page.getByRole('heading', { name: '1 price needs your yes' })).toBeVisible();
    await looksRight(page, 'after-quotes');
    await page.getByRole('button', { name: 'Look at it' }).click();
    await page.getByRole('button', { name: /^Yes, send it for R99.000/ }).click();
    await expect(done(page)).toContainText('The price is out');

    const buyer = await someone(browser);
    await enter(buyer, owner, centre);
    await menu(buyer, 'Store');
    await buyer.getByRole('button', { name: 'Your own price' }).click();
    await expect(buyer.getByRole('heading', { name: '2 prices wait for you' })).toBeVisible();
    await looksRight(buyer, 'after-my-prices');
    await buyer.getByRole('button', { name: /^Open: Ultrasound/ }).filter({ visible: true }).click();
    await expect(buyer.getByText('With training for two nurses', { exact: true })).toBeVisible();
    await looksRight(buyer, 'after-compare');
    await buyer.getByRole('button', { name: 'Take this one' }).click();
    await buyer.getByRole('button', { name: /^Order for R99.000/ }).click();
    await expect(buyer.getByText('Choose how you pay.')).toBeVisible();
    await buyer.getByRole('button', { name: /after/i }).last().click();
    await buyer.getByRole('button', { name: /^Order for R99.000/ }).click();
    await expect(done(buyer)).toContainText('The order is out');
    await expect(buyer.getByRole('heading', { name: 'Delivery', exact: true }).or(buyer.getByText('The vendor said yes')).first()).toBeVisible();

    await buyer.goto('/centre/quotes/new');
    await buyer.getByLabel(/^In your words/).fill('A wheelchair for the front desk');
    await buyer.getByRole('button', { name: new RegExp(shop) }).last().click();
    await looksRight(buyer, 'after-ask');
    await buyer.getByRole('button', { name: 'Ask now' }).click();
    await expect(done(buyer)).toContainText('You have asked');
    await buyer.close();
});
