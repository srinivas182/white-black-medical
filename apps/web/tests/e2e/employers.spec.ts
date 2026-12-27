import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
const today = (add = 0) => { const d = new Date(Date.now() + add * 86_400_000); return new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Johannesburg' }).format(d); };
const enter = async (page: Page, phone: string, place: RegExp) => { await signIn(page, phone); await page.getByRole('button', { name: place }).click(); await setUpSecondStep(page); await page.getByRole('button', { name: place }).click(); };

test('a group is booked, a doctor decides, the worker says yes, and the employer never learns why', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, company, patient] = [number(), number(), number()];
    const centre = `Work ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--letters=${patient}`, `--employers=${company}`]);
    await enter(page, owner, new RegExp(centre));
    await menu(page, 'Employers');
    await expect(page.getByRole('heading', { name: 'Months to invoice' })).toBeVisible();
    await looksRight(page, 'employers-board');

    // A new employer: a price is missing, then it is there.
    await press(page, 'New');
    await page.getByLabel(/^Name of the employer/).fill('Demo Bakery');
    await page.getByLabel(/^Whom do you call/).fill('Ann, 010 555 0140');
    await page.getByLabel('Agreement signed on').fill(today(-2));
    await page.getByLabel(/^Last day/).fill(today(200));
    await press(page, 'Let the employer in');
    await expect(page.getByText('Type a price, for example 450.')).toBeVisible();
    await page.getByRole('textbox', { name: /^Price/ }).fill('450');
    await looksRight(page, 'employers-new');
    await press(page, 'Let the employer in');
    await expect(done(page)).toContainText('Demo Bakery is here');
    await press(page, 'New day for a group');
    await page.getByLabel('Day', { exact: true }).fill(today(5));
    await expect(page.getByText('Room for 12 people.')).toBeVisible();
    await press(page, 'Open the day');
    await expect(page.getByRole('heading', { name: '0 people come' })).toBeVisible();

    // The people of the builders are here today.
    await page.goto('/centre/employers');
    await press(page, 'Open the next day');
    const karen = page.getByRole('listitem', { name: 'Karen Louw' });
    await karen.getByRole('button', { name: 'Karen Louw is here' }).click();
    await karen.getByRole('button', { name: /^Whose file is it/ }).click();
    await expect(karen.getByText('Register the person first')).toBeVisible();
    await looksRight(page, 'employers-day');
    const musa = page.getByRole('listitem', { name: 'Musa Mabaso' });
    await musa.getByRole('button', { name: 'Musa Mabaso is here' }).click();
    await musa.getByRole('button', { name: /^Write the paper/ }).click();
    await page.getByRole('button', { name: /^Fit, with limits/ }).click();
    await page.getByLabel(/^What must this person not do/).fill('No ladders, because of the epilepsy and depression');
    await page.getByLabel(/^Until and with/).fill(today(60));
    await page.getByLabel(/^I examined this person/).check();
    await press(page, 'Sign it');
    await expect(page.getByText('These words tell something about the illness.', { exact: false })).toBeVisible();
    await page.getByLabel(/^What must this person not do/).fill('No ladders, no work above 2 metres');
    await looksRight(page, 'employers-sign');
    await press(page, 'Sign it');
    await expect(done(page)).toContainText('is signed');
    await expect(page.getByText('The employer sees nothing.')).toBeVisible();
    await looksRight(page, 'employers-paper');
    const hand = page.url();

    // The employer: Musa has no paper yet, like everybody without one.
    const boss = await someone(browser);
    await enter(boss, company, /Demo Builders/);
    await expect(boss.getByText(/^Next day:/)).toBeVisible();
    await looksRight(boss, 'company-home');
    await menu(boss, 'Fit for work');
    await expect(boss.getByRole('list', { name: 'No paper' }).getByText('Musa Mabaso')).toBeVisible();

    // Without a phone: read on paper, and said at the desk.
    await page.getByLabel(/^The worker has read it/).check();
    await press(page, 'Said it here');
    await press(page, 'Write down the yes');
    await expect(page.getByText('The employer can see it.')).toBeVisible();
    await boss.reload();
    await expect(boss.getByText('Must not do: No ladders, no work above 2 metres').filter({ visible: true }).first()).toBeVisible();
    await looksRight(boss, 'company-papers');
    await press(boss, 'Open the paper of Musa Mabaso');
    await expect(boss.getByText('This paper names no illness.', { exact: false })).toBeVisible();
    await looksRight(boss, 'company-paper');
    await page.goto(hand);
    await expect(page.getByText('Nomsa Zulu')).toBeVisible();

    // The own list, a time for each, and invoices without a name.
    await boss.goto('/employer/book');
    await press(boss, 'Add');
    await boss.getByLabel('People', { exact: true }).fill('Lebo Tau; 2001; Painter\nRosa Lee');
    await expect(boss.getByText('The work is missing in line 2.')).toBeVisible();
    await boss.getByLabel('People', { exact: true }).fill('Lebo Tau; 2001; Painter\nRosa Lee; 2002; Cook');
    await press(boss, 'Add to the list');
    await expect(done(boss)).toContainText('2 people are new');
    await boss.getByRole('button', { name: 'Give people a time' }).last().click();
    await boss.getByLabel(/^Lebo Tau/).check();
    await boss.getByLabel(/^Rosa Lee/).check();
    await looksRight(boss, 'company-give');
    await press(boss, 'Give 2 people a time');
    await expect(done(boss)).toContainText('2 people have a time');
    await looksRight(boss, 'company-book');
    await menu(boss, 'Invoices');
    await looksRight(boss, 'company-invoices');

    // The worker with an own account.
    const zanele = await someone(browser);
    await signIn(zanele, patient);
    await zanele.getByLabel('Birth date').fill('1991-04-17');
    await press(zanele, 'Open');
    await expect(zanele.getByLabel('Birth date')).toHaveCount(0);
    await zanele.goto('/me/share');
    await press(zanele, 'Read them');
    await expect(zanele.getByRole('heading', { name: '1 paper waits for you' })).toBeVisible();
    await looksRight(zanele, 'work-mine');
    await press(zanele, 'Yes, my employer may see it');
    await expect(done(zanele)).toContainText('Your employer can see it now');
    await boss.goto('/employer/papers');
    await expect(boss.getByText('Must not do: No work at night').filter({ visible: true }).first()).toBeVisible();
    await zanele.reload();
    await expect(zanele.getByText('Nomsa Zulu')).toBeVisible();
    await press(zanele, 'Stop it now');
    await boss.reload();
    await expect(boss.getByText('Must not do: No work at night')).toHaveCount(0);

    // One invoice for the month.
    await page.goto('/centre/employers');
    await press(page, 'Make the invoice for Demo Builders');
    await expect(page.getByText('Names of people do not stand on this paper.')).toBeVisible();
    await looksRight(page, 'employers-invoice');
    await press(page, 'It is paid');
    await expect(page.getByText('Look in the account first.')).toBeVisible();
    await page.getByLabel('I saw the whole amount in the account').check();
    await press(page, 'It is paid');
    await expect(done(page)).toContainText('Paid');

    // Stopped: the next click of the employer is refused.
    await page.goto('/centre/employers');
    await press(page, 'Open Demo Builders');
    await looksRight(page, 'employers-one');
    await press(page, 'Stop this employer');
    await page.getByLabel('Why does it end?').fill('Only a test');
    await press(page, 'Stop it now');
    await expect(done(page)).toContainText('It is stopped');
    await boss.reload();
    await expect(boss.getByText('You have no open access there.', { exact: false })).toBeVisible();
});
