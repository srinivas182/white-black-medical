import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
async function hq(page: Page, phone: string, name: string, role?: string) {
    artisan('hq:add', phone, name, ...(role ? [role] : []));
    await signIn(page, phone);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();
}

test('the person on call takes an alarm, and says later what it was', async ({ page }) => {
    test.setTimeout(150_000);
    const [me, other] = [number(), number()];
    const mine = `Naledi ${me.slice(5)}`;
    artisan('hq:add', other, 'Sipho Nkosi', 'hq-support');
    artisan('hq:add', me, mine, 'hq-support');
    artisan('demo:watch', me, other, `--about=${me}`);
    await hq(page, me, mine, 'hq-support');
    await menu(page, 'On call');
    await expect(page.getByRole('heading', { name: 'Who is on call' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'What the program looks at' })).toBeVisible();
    await looksRight(page, 'on-call');
    // Other tests have their alarms on this page too. All of them look the same, so each takes any free one.
    await page.getByRole('button', { name: /^(I take it|Take it over): Pages are slow/ }).first().click();
    await expect(done(page)).toContainText('You have it');
    await page.getByRole('button', { name: 'Write a note: Pages are slow' }).first().click();
    await page.getByLabel('What did you find?').fill('A centre brings in 2 000 patients.');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await page.getByRole('button', { name: 'What happened: Pages are slow' }).first().click();
    await expect(page.getByText('took it', { exact: false }).first()).toBeVisible();
    await page.getByRole('button', { name: 'Say what it was: Pages break' }).first().click();
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Say in a sentence what it was, and what helped.')).toBeVisible();
    await page.getByLabel('What was it, and what helped?').fill('A new report broke. We took it back.');
    await looksRight(page, 'on-call-taken');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    // Two browsers can write about the same one. Then the second one is told so.
    await expect(page.getByRole('status').or(page.getByRole('alert')).filter({ hasText: /Thank you|Somebody was faster/ })).toBeVisible();
});

test('a super admin plans a week, and adds another cell', async ({ page }) => {
    test.setTimeout(150_000);
    const [me, other] = [number(), number()];
    const [boss, next, cell] = [`Lindiwe ${me.slice(5)}`, `Sipho ${other.slice(5)}`, `za-${me.slice(4)}`];
    artisan('hq:add', other, next, 'hq-support');
    await hq(page, me, boss);
    await menu(page, 'On call');
    await page.getByRole('button', { name: /^(Plan|Change): From/ }).last().click();
    await page.getByLabel('Comes next, after 10 minutes').selectOption({ label: `${next}, Support` });
    await page.getByLabel('Is called first').selectOption({ index: 0 });
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(page.getByText('Choose who is called first.')).toBeVisible();
    await page.getByLabel('Is called first').selectOption({ label: `${boss}, Super admin` });
    await looksRight(page, 'on-call-plan');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(done(page)).toContainText('Planned');

    await page.goto('/hq/cells');
    await expect(page.getByRole('heading', { name: 'All cells' })).toBeVisible();
    await page.getByRole('button', { name: 'Add a cell' }).click();
    await page.getByLabel('Name for people').fill(`Durban ${me.slice(5)}`);
    await page.getByLabel('Short name').fill(cell);
    await page.getByLabel('Address').fill('za3.example');
    await page.getByRole('button', { name: 'Add it' }).click();
    await expect(page.getByText('Type the address without a page')).toBeVisible();
    await page.getByLabel('Address').fill(`https://${cell}.example`);
    await looksRight(page, 'cells-add');
    await page.getByRole('button', { name: 'Add it' }).click();
    await expect(done(page)).toContainText('It is on the list');
    await expect(page.getByTestId('cell-secret')).toHaveText(/^[0-9a-f]{64}$/);
    await looksRight(page, 'cells');
    await page.getByRole('button', { name: `Take off the list: Durban ${me.slice(5)}` }).click();
    await page.getByLabel('Why?').fill('Only a test of the page');
    await page.getByRole('button', { name: 'Take it off the list' }).click();
    await expect(done(page)).toContainText('Taken off the list');
});
