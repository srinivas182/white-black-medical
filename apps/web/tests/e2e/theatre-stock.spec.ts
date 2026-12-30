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

test('what an operation used: a label, a stop, who carries it, and what the vendor reads', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [desk, patient, surgeon, boss] = [number(), number(), number(), number()];
    const centre = `Hillside ${desk.slice(5)}`;
    const shop = `Demo Bones ${boss.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:shop', boss, shop]);
    execFileSync('php', ['artisan', 'demo:centre', number(), centre, `--beds=${desk}`, `--coming=${patient}`, `--operations=${surgeon}`, '--shelf', '--cases=', '--theatre', `--theatre-stock=${boss}`]);

    await come(page, boss, centre);
    await page.goto('/centre/theatre');
    await page.getByRole('row', { name: /at the hip/ }).or(page.getByRole('listitem').filter({ hasText: 'at the hip' })).getByRole('button', { name: /^Open/ }).click();
    await page.getByRole('button', { name: /^What was used/ }).click();
    await expect(page.getByRole('heading', { name: '5 things stay in the body' })).toBeVisible();

    // A label with batch and number. Then what it is, how many, and where.
    await page.getByLabel(/^Scan the label/).fill('(01)02000001000014(17)300101(10)PL-70(21)EX4300');
    await page.getByRole('button', { name: 'Look' }).click();
    await expect(page.getByText(/batch PL-70, number EX4300/)).toBeVisible();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Choose what happened with it.')).toBeVisible();
    await page.getByRole('button', { name: 'What happened: Stays in the body' }).click();
    await page.getByLabel(/^Where in the body/).fill('Example: second plate');
    await looksRight(page, 'used-write');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('It can be found by its batch');
    await expect(page.getByRole('heading', { name: '6 things stay in the body' })).toBeVisible();

    // A batch that was called back stops.
    await page.getByLabel(/^Or find it on the shelf/).fill('mesh');
    await page.getByRole('button', { name: /^Take: Example: mesh/ }).click();
    await expect(page.getByText('Stop. This batch was called back.')).toBeVisible();
    await page.getByRole('button', { name: 'What happened: Used up' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText(/Take another one. If it was used all the same/)).toBeVisible();
    await looksRight(page, 'used-stop');
    await page.getByRole('button', { name: 'Back', exact: true }).click();

    // Something that a company brought.
    await page.getByRole('button', { name: 'Somebody brought it for this operation' }).click();
    await page.getByLabel(/^Name/).fill('Example: short nail');
    await page.getByLabel('Batch', { exact: true }).fill('SN-1');
    await page.getByLabel(/^Who brought it/).fill('Demo Bones');
    await page.getByRole('button', { name: 'What happened: Opened, not used' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await page.getByRole('button', { name: 'Now: Closed' }).click();
    await expect(done(page)).toContainText('The time is written down');
    await page.getByRole('button', { name: 'Now: Patient leaves the room' }).click();
    await expect(page.getByText('Time in the theatre')).toBeVisible();
    await looksRight(page, 'used-file');

    await page.goto('/centre/theatre/things');
    await expect(page.getByText('Brought by Demo Bones').first()).toBeVisible();
    await looksRight(page, 'used-board');
    await page.getByLabel(/^Batch, serial number or name/).fill('PL-70');
    await page.getByRole('button', { name: 'Find' }).click();
    await expect(page.getByRole('heading', { name: /\d people/ })).toBeVisible();
    await looksRight(page, 'used-found');
    await page.getByRole('button', { name: /^Ordered or paid/ }).first().click();
    await page.getByLabel('Number of the order or the bill').fill('Bill 12');
    await page.getByRole('button', { name: 'Take it off the list' }).click();
    await expect(done(page)).toContainText('Off the list');

    // The same person also works in a shop here. It sees goods, and never for whom.
    await page.goto('/start');
    await page.getByRole('button', { name: new RegExp(shop) }).click();
    await expect(page.getByRole('heading', { name: shop }).or(page.getByText(shop).first()).first()).toBeVisible();
    await page.goto('/vendor/used');
    await expect(page.getByRole('heading', { name: 'Used in an operation' })).toBeVisible();
    await expect(page.getByText(centre).first()).toBeVisible();
    await expect(page.getByText('Maria')).toHaveCount(0);
    await page.getByRole('button', { name: /^Answer:/ }).first().click();
    await page.getByRole('textbox', { name: /^Answer/ }).fill('New one, order 88');
    await page.getByRole('button', { name: 'We have seen it' }).click();
    await expect(done(page)).toContainText('The hospital sees your answer');
    await looksRight(page, 'used-vendor');

    // What the patient carries, on the own page.
    const home = await someone(browser);
    await signIn(home, patient);
    await home.getByLabel('Your birth date').fill('1983-02-25');
    await home.getByRole('button', { name: 'Open' }).click();
    await home.getByRole('button', { name: 'What I carry in my body' }).click();
    await expect(home.getByRole('heading', { name: 'You carry one thing in your body' })).toBeVisible();
    await expect(home.getByText('HX77')).toBeVisible();
    await looksRight(home, 'used-home');
});
