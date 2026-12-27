import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('somebody goes to a home, the bag changes hands, and a result comes back on paper', async ({ page: taker, browser }) => {
    test.setTimeout(420_000);
    const [boss, collector, mother] = [number(), number(), number()];
    const centre = `Out ${boss.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', boss, centre, `--tests=${collector}`, `--outside=${mother}`]);

    // The patient sees who comes, before anybody rings.
    const patient = await someone(browser);
    await signIn(patient, mother);
    await patient.getByLabel('Your birth date').fill('1948-05-21');
    await press(patient, 'Open');
    await expect(patient.getByLabel('Your birth date')).toHaveCount(0);
    await patient.goto('/me/treatment');
    await expect(patient.getByText('Kabelo Mokoena comes to: 4 Demo Street')).toBeVisible();
    await press(patient, 'Another time, please');
    await looksRight(patient, 'collect-patient');
    await patient.close();

    // At the home: on the way, at the door, take, done.
    await enter(taker, collector, centre);
    await menu(taker, 'Tests');
    await taker.getByText('Visits at home, bags on the way').locator('xpath=../..').getByRole('button', { name: 'Open' }).click();
    await expect(taker.getByRole('heading', { name: 'One bag was too warm or too cold' })).toBeVisible();
    await looksRight(taker, 'collect-board');
    await press(taker, 'I am on my way');
    await expect(done(taker)).toContainText('Drive safely');
    await press(taker, 'I am at the door');
    await expect(taker.getByText('A dog. The daughter opens')).toBeVisible();
    await press(taker, 'Take the samples');
    await taker.getByRole('checkbox', { name: /^The patient said/ }).check();
    await taker.getByLabel('Birth date that the patient says').fill('1948-05-21');
    await press(taker, 'ID or other paper');
    await press(taker, 'Check and make the labels');
    await expect(taker.getByRole('button', { name: 'Print the labels' })).toBeVisible();
    for (let i = 0; i < 2; i++) {
        const row = taker.getByRole('listitem').filter({ has: taker.getByLabel(/^Label on the tube/) }).first();
        const code = (await row.getByText(/^[A-Z0-9]{5}-[A-Z0-9]{5}$/).textContent())!.trim();
        await row.getByLabel(/^Label on the tube/).fill(code);
        await row.getByRole('button', { name: 'It is taken' }).click();
        await expect(taker.getByText(code, { exact: true }).filter({ visible: true })).toBeVisible();
        await expect(taker.getByLabel(/^Label on the tube/)).toHaveCount(1 - i);
    }
    await taker.goto('/centre/collect');
    await press(taker, 'It is done');
    await expect(done(taker)).toContainText('Done');

    // The bag: how warm, and a label without a name.
    await taker.goto('/centre/tests');
    await press(taker, /^Pack a bag for Vaal Laboratory, in the cool box/);
    await taker.getByLabel('Who takes it along?').fill('Sipho');
    await press(taker, 'It goes now');
    await expect(taker.getByText(/^Type what the thermometer/)).toBeVisible();
    await taker.getByLabel(/^How warm is it in the box/).fill('4,5');
    await press(taker, 'It goes now');
    await expect(taker.getByRole('heading', { name: 'From hand to hand' })).toBeVisible();
    await press(taker, 'Label for the outside');
    await expect(taker.getByText('Nomvula')).toHaveCount(0);
    await looksRight(taker, 'collect-label');
    const code = (await taker.getByText(/^[A-Z0-9]{5}-[A-Z0-9]{5}$/).textContent())!.trim();

    // The courier has no account, and measures too warm.
    const courier = await someone(browser);
    await courier.goto(`/carry/${code.replace('-', '')}`);
    await expect(courier.getByLabel(/^Code on the outside/)).toHaveValue(code);
    await looksRight(courier, 'collect-door');
    await press(courier, 'Open it');
    await courier.getByLabel('Your name').fill('Sipho Demo');
    await courier.getByLabel(/^How warm is it in the box/).first().fill('9.5');
    await press(courier, 'I have it now');
    await expect(done(courier)).toContainText('Written down');
    await expect(courier.getByText('9.5 °C, too warm')).toBeVisible();
    await looksRight(courier, 'collect-carry');

    // Two people at the centre: a warm bag needs a word of the laboratory, a result needs two pairs of eyes.
    const owner = await someone(browser);
    await enter(owner, boss, centre);
    await owner.goto('/centre/collect');
    await owner.getByRole('button', { name: /^Open the bag for Vaal Laboratory, Sipho Demo/ }).click();
    await looksRight(owner, 'collect-bag');
    await press(owner, 'I have asked the laboratory');
    await owner.getByLabel(/^Who did you ask/).fill('Nomsa Dube: still good, they test it today');
    await press(owner, 'Write it down');
    await expect(owner.getByText('Nomsa Dube: still good')).toBeVisible();
    await owner.goto('/centre/collect');
    await owner.getByRole('button', { name: 'Type the result: Kidney test of Refilwe Tau' }).first().click();
    await owner.getByLabel('Number of the report').fill('VL 2207');
    await owner.getByLabel('Signed there by').fill('Dr Demo');
    await owner.getByLabel('Day of the report').fill(new Date(Date.now() + 2 * 3_600_000).toISOString().slice(0, 10));
    await owner.getByLabel(/^Demo value K/).fill('88');
    await looksRight(owner, 'collect-type');
    await press(owner, 'Give it to a second person');
    await expect(done(owner)).toContainText('Typed');
    await owner.getByRole('button', { name: /^Compare: Kidney test/ }).click();
    await expect(owner.getByText('Take the paper in your hand:')).toBeVisible();
});
