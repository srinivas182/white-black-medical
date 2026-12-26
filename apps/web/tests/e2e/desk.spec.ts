import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
/** The desk also says if there is internet, so a message is known by its words. */
const says = (page: Page, text: string) => expect(page.getByRole('status').filter({ hasText: text }).first()).toBeVisible({ timeout: 20_000 });
const CODE = 'mango-lorry-7';
interface Pack { until: string; visits: { patient: string; state: string; number: number | null; billed: boolean }[] }

async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    // The place is chosen when its menu is there.
    await expect(page.getByRole('heading', { level: 1 })).toContainText('My day');
}
async function ready(page: Page) {
    await page.goto('/centre/desk');
    await page.getByLabel(/^Your code/).fill('12345678');
    await press(page, 'Get this computer ready');
    await expect(page.getByRole('alert').filter({ hasText: 'easy to guess' })).toBeVisible();
    await page.getByLabel(/^Your code/).fill(CODE);
    await page.getByLabel('The same code again').fill(CODE);
    await press(page, 'Get this computer ready');
    await says(page, 'This computer is ready');
}
async function unlock(page: Page, code = CODE) {
    await page.getByLabel('Your code').fill(code);
    await press(page, 'Open');
}
async function person(page: Page, first: string, last: string, birth: string) {
    await page.getByLabel('First name').fill(first);
    await page.getByLabel('Last name').fill(last);
    await page.getByLabel('Birth date').fill(birth);
    await press(page, 'Female');
}
/** The list of the server, as the page itself gets it. */
const pack = async (page: Page): Promise<Pack> => (await page.request.get('/centre/desk/pack', { headers: { Accept: 'application/json' } })).json() as Promise<Pack>;

test('two desks work for two hours without internet, and nothing is lost or double', async ({ page, browser }) => {
    test.setTimeout(300_000);
    // The desk locks after a quarter of an hour, and at midnight the list of the day goes on purpose. So this needs a day that is not nearly over.
    const [hour, minute] = new Date().toLocaleTimeString('en-GB', { timeZone: 'Africa/Johannesburg' }).split(':').map(Number) as [number, number];
    test.skip(hour === 23 && minute >= 30, 'The day is nearly over in South Africa.');
    const [owner, second] = [number(), number()];
    const centre = `Desk ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--desk=${second}`]);
    const other = await someone(browser);
    await enter(page, owner, centre);
    await enter(other, second, centre);
    await ready(page);
    await looksRight(page, 'desk-ready');
    await ready(other);
    const before = await pack(page);

    // The line breaks. The program says so, and shows the way.
    await page.goto('/centre/queue');
    await expect(page.getByRole('heading', { name: 'Waiting', exact: true })).toBeVisible();
    await page.context().setOffline(true);
    await other.context().setOffline(true);
    await expect(page.getByRole('status', { name: 'Internet' })).toContainText('No internet');
    await press(page, 'Go to the desk');
    await expect(page.getByRole('heading', { name: 'The desk without internet' })).toBeVisible();
    await unlock(page, 'wrong-code-1');
    await expect(page.getByRole('alert')).toContainText('This is not your code');
    await looksRight(page, 'desk-door');
    await page.clock.install();
    await unlock(page);
    await expect(page.getByRole('heading', { name: 'Still expected' })).toBeVisible();

    // Three arrive, one of them twice by a quick finger, and one goes through the whole visit.
    for (const name of ['Thabo Radebe', 'Naledi Zwane', 'Willem Venter']) {
        await press(page, `${name} has arrived`);
        await expect(page.getByRole('button', { name: `${name} goes in`, exact: true })).toBeVisible();
    }
    await press(page, 'Thabo Radebe goes in');
    await press(page, 'The visit of Thabo Radebe is done');

    // Somebody without appointment, with a mistake first.
    await press(page, 'Somebody without appointment');
    await press(page, 'Give a number');
    await expect(page.getByText('Type the first name.')).toBeVisible();
    await person(page, 'Precious', 'Mabaso', '1992-05-06');
    await press(page, /^Soon/);
    await page.getByLabel('Why?').fill('Small child with fever');
    await looksRight(page, 'desk-walk-in');
    await press(page, 'Give a number');
    await says(page, 'Number');
    await expect(page.getByRole('heading', { name: 'Next: Precious Mabaso' })).toBeVisible();

    // Cash with a paper.
    await press(page, 'Cash from Precious Mabaso');
    await page.getByLabel(/^Cash given/).fill('600');
    await expect(page.getByText('Give back R80')).toBeVisible();
    await looksRight(page, 'desk-cash');
    await press(page, 'Take the cash and print');
    await expect(page.getByRole('heading', { name: 'Receipt for cash' })).toBeVisible();
    await looksRight(page, 'desk-receipt');
    await press(page, 'Back to the desk');
    await looksRight(page, 'desk-offline');

    // Two hours later it has locked itself. Closing the window loses nothing either.
    const left = Date.parse(before.until) - Date.now() - 300_000;
    await page.clock.fastForward(Math.max(16 * 60_000, Math.min(2 * 3_600_000, left)));
    await expect(page.getByLabel('Your code')).toBeVisible();
    await page.reload();
    await unlock(page);
    await expect(page.getByRole('heading', { name: 'Next: Precious Mabaso' })).toBeVisible();
    await press(page, 'Wants an appointment');
    await person(page, 'Gugu', 'Mthembu', '1970-01-02');
    await page.getByLabel(/^Phone number/).fill('082 555 0144');
    await press(page, 'Write it down');
    await says(page, 'Written down');
    await press(page, 'Precious Mabaso goes in');
    // A wrong tap that did not leave this computer.
    await press(page, 'Fatima Ismail has arrived');
    await press(page, /^Take back: Has arrived, Fatima Ismail/);
    await expect(page.getByRole('button', { name: 'Fatima Ismail has arrived', exact: true })).toBeVisible();

    // The other desk writes down the same two people, and one who is here already under almost the same name.
    await other.goto('/desk');
    await unlock(other);
    await press(other, 'Naledi Zwane has arrived');
    await expect(other.getByRole('button', { name: 'Naledi Zwane goes in', exact: true })).toBeVisible();
    for (const [first, last, birth] of [['Precious', 'Mabaso', '1992-05-06'], ['Palessa', 'Mokwena', '1980-04-15']] as const) {
        await press(other, 'Somebody without appointment');
        await person(other, first, last, birth);
        await press(other, 'Give a number');
        await says(other, 'Number');
    }

    // It is back. Everything goes by itself.
    await page.context().setOffline(false);
    await press(page, 'Try now');
    await expect(page.getByText('Internet is there')).toBeVisible({ timeout: 30_000 });
    await expect(page.getByRole('heading', { name: 'This needs you' })).toHaveCount(0);
    await expect(page.getByText('Nothing waits. Everything is sent.')).toBeVisible({ timeout: 30_000 });
    await other.context().setOffline(false);
    await press(other, 'Try now');
    await expect(other.getByRole('heading', { name: '2 things need you' })).toBeVisible({ timeout: 30_000 });
    await looksRight(other, 'desk-question');
    await other.getByRole('listitem', { name: /Precious Mabaso/ }).getByRole('button', { name: /^The same person/ }).first().click();
    await expect(other.getByRole('heading', { name: 'One thing needs you' })).toBeVisible();
    await other.getByRole('listitem', { name: /Palessa Mokwena/ }).getByRole('button', { name: /^The same person/ }).first().click();
    await expect(other.getByText('Nothing waits. Everything is sent.')).toBeVisible();

    // Now the server has each of them once, with one number and one bill.
    const after = await pack(page);
    const of = (name: string) => after.visits.filter((v) => v.patient === name);
    expect(after.visits).toHaveLength(before.visits.length + 1);
    expect(of('Thabo Radebe')).toMatchObject([{ state: 'done' }]);
    expect(of('Naledi Zwane')).toMatchObject([{ state: 'arrived' }]);
    expect(of('Willem Venter')).toMatchObject([{ state: 'arrived' }]);
    expect(of('Palesa Mokwena')).toMatchObject([{ state: 'arrived' }]);
    expect(of('Precious Mabaso')).toMatchObject([{ state: 'inside', billed: true }]);
    expect(of('Fatima Ismail')).toMatchObject([{ state: 'booked', number: null }]);
    const numbers = after.visits.flatMap((v) => (v.number === null ? [] : [v.number]));
    expect(new Set(numbers).size).toBe(numbers.length);
    await press(page, 'Back to the program');
    await menu(page, 'Without internet');
    await expect(page.getByText(/Precious Mabaso paid R520\. Bill \d+, paper/).filter({ visible: true })).toBeVisible();
    await looksRight(page, 'desk-later');

    // Signing out takes the list off this computer.
    await other.goto('/centre/desk');
    await expect(other.getByRole('heading', { name: 'This computer is ready' })).toBeVisible();
    await other.goto('/start');
    await press(other, 'Sign out');
    await expect(other.getByLabel('Phone number')).toBeVisible();
    await other.goto('/desk');
    await expect(other.getByRole('heading', { name: 'This computer is not ready' })).toBeVisible();
    await other.close();
});
