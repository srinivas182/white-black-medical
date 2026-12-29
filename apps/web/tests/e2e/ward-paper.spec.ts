import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
const CODE = 'mango-lorry-7';

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await expect(page.getByRole('heading', { level: 1 })).toContainText('My day');
}
/** A printer in a test: it only counts. */
const printer = (page: Page) => page.addInitScript(() => { window.print = () => { document.documentElement.dataset.printed = String(Number(document.documentElement.dataset.printed ?? 0) + 1); }; });
const printed = (page: Page, n: string) => expect(page.locator('html')).toHaveAttribute('data-printed', n);

test('a ward prints its list without network, types it in later, and a second person compares', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, desk] = [number(), number()];
    const centre = `Hillside ${desk.slice(5)}`;
    artisan('demo:centre', owner, centre, `--beds=${desk}`, '--round=', '--paper');
    artisan('tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => App\\Centres\\StaffMember::query()->get()->first(fn ($m) => $m->name === 'Zodwa Mthembu')->update(['roles' => ['ward-nurse']]));`);
    await printer(page);
    await come(page, desk, centre);
    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Without network' }).click();
    await expect(page.getByRole('heading', { name: /^The papers? of/ })).toBeVisible();
    // The computer of the ward gets ready while there is a line.
    await page.getByLabel(/^Your code/).fill(CODE);
    await page.getByLabel('The same code again').fill('something else');
    await page.getByRole('button', { name: 'Get this computer ready' }).click();
    await expect(page.getByText('The two are not the same.')).toBeVisible();
    await page.getByLabel('The same code again').fill(CODE);
    await page.getByRole('button', { name: 'Get this computer ready' }).click();
    await expect(page.getByRole('heading', { name: 'This computer is ready' })).toBeVisible({ timeout: 30_000 });
    await looksRight(page, 'paper-board');

    // With a line: the page prints, and it is written down.
    await page.getByRole('button', { name: 'Print the list of Ward A' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Ward A' })).toBeVisible();
    await expect(page.getByText('nobody wrote anything down. Ask the patient.').first()).toBeVisible();
    await page.getByRole('button', { name: 'Print this list' }).click();
    await printed(page, '1');
    await looksRight(page, 'paper-sheet');
    // Ward, time and page number stand on every sheet: the content policy once swallowed this rule.
    expect(await page.evaluate(() => document.adoptedStyleSheets.some((x) => [...x.cssRules].some((r) => r.cssText.includes('counter(page)'))))).toBe(true);
    if (process.env.PAPER) await page.pdf({ path: process.env.PAPER, preferCSSPageSize: true });
    await page.getByRole('button', { name: 'Without network' }).click();
    await expect(page.getByText(/^Printed .*Zodwa Mthembu$/)).toBeVisible();

    // The line breaks. The list opens with the own code.
    await page.context().setOffline(true);
    await expect(page.getByRole('status', { name: 'Internet' })).toContainText('Open the list of your ward');
    await page.getByRole('button', { name: 'Open the list of the ward' }).click();
    await expect(page.getByRole('heading', { name: 'The wards without internet' })).toBeVisible();
    await page.getByLabel('Your code').fill('not-my-code');
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(page.getByText('This is not your code. Capital letters count.')).toBeVisible();
    await page.getByLabel('Your code').fill(CODE);
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Print the list of your ward' })).toBeVisible();
    await expect(page.getByText('No internet', { exact: true })).toBeVisible({ timeout: 20_000 });
    await looksRight(page, 'paper-dark');
    await page.getByRole('button', { name: 'Print the list of Ward A' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Ward A' })).toBeVisible();
    await printed(page, '1');
    await page.context().setOffline(false);

    // It is back: what was printed in the dark is known, and the papers are typed in.
    await page.goto('/centre/beds/paper');
    await expect(async () => { await page.reload(); await expect(page.getByText(/^Printed .*Zodwa Mthembu, without network$/)).toBeVisible({ timeout: 3000 }); }).toPass({ timeout: 40_000 });
    await page.getByRole('button', { name: /^Open Ward A/ }).first().click();
    await expect(page.getByRole('heading', { name: /missing$/ })).toBeVisible();
    const inside = (await page.getByText(/^From .* until .*Written down by/).innerText()).match(/until .*?(\d\d:\d\d)/)?.[1] ?? '';
    await page.getByLabel('Day', { exact: true }).fill(await page.getByLabel('Day', { exact: true }).getAttribute('max') ?? '');
    await page.getByRole('button', { name: 'What we saw' }).click();
    await page.getByLabel(/^The words/).fill('Gave 5 mg');
    await page.getByRole('button', { name: 'Type in this line' }).click();
    await expect(page.getByText('Choose whose name stands on the paper.')).toBeVisible();
    await expect(page.getByText('Write the time that stands on the paper.')).toBeVisible();
    await page.getByLabel('Time (on the paper)').fill(inside);
    await page.getByLabel('Whose name stands there?').selectOption({ label: 'Sister Grace Moloi' });
    await page.getByRole('button', { name: 'Type in this line' }).click();
    await expect(page.getByText('This looks like a medicine with a dose.')).toBeVisible();
    await page.getByLabel(/^The words/).fill('Slept well');
    await page.getByRole('button', { name: 'Type in this line' }).click();
    await expect(done(page)).toContainText('It is in the program');
    await expect(page.getByText(/^From paper, typed in by Zodwa Mthembu/)).toBeVisible();
    await looksRight(page, 'paper-gap');
    await page.getByRole('button', { name: 'All is typed in' }).click();
    await expect(done(page)).toContainText('This patient is done');
    const none = page.getByRole('button', { name: 'Nothing stood on the paper' });
    while (await none.isVisible()) {
        const before = await page.getByText('Missing', { exact: true }).count();
        await none.click();
        await expect(page.getByText('Missing', { exact: true })).toHaveCount(before - 1);
        await page.waitForTimeout(300);
    }
    await expect(page.getByText('You typed a part of it. Give the papers to a colleague.')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Everything is in' })).toHaveCount(0);
    const url = page.url();

    const other = await someone(browser);
    await come(other, owner, centre);
    await other.goto(url);
    await expect(other.getByRole('heading', { name: 'You compare' })).toBeVisible();
    await other.getByRole('button', { name: 'Everything is in' }).click();
    await expect(other.getByText('Compare each paper with the program, then tick the box.')).toBeVisible();
    await other.getByRole('checkbox', { name: /^Each line of each paper/ }).click();
    await other.getByRole('button', { name: 'Everything is in' }).click();
    await expect(done(other)).toContainText('Everything is in');

    // The hospital decides how often, and the card for the wall has its numbers.
    await other.getByRole('button', { name: 'Card for the wall' }).click();
    await expect(other.getByRole('heading', { name: 'When the network is gone' })).toBeVisible();
    await looksRight(other, 'paper-card');
    await other.getByRole('button', { name: 'Without network' }).click();
    await other.getByRole('button', { name: 'We have practised' }).click();
    await other.getByRole('button', { name: 'Write it down' }).click();
    await expect(other.getByText('Choose who took part.')).toBeVisible();
    await other.getByRole('button', { name: 'Ward B', exact: true }).click();
    await other.getByRole('checkbox', { name: 'The list opened without network' }).click();
    await other.getByRole('checkbox', { name: 'Sister Grace Moloi' }).click();
    await other.getByLabel('What went wrong, and what do you change?').fill('No pens at the bed. We put some there');
    await looksRight(other, 'paper-drill');
    await other.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(other)).toContainText('The practice is written down');
});
