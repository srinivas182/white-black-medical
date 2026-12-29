import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

test('HQ gets a new cell ready, sees where the next centre goes, and writes down what it costs', async ({ page }) => {
    test.setTimeout(150_000);
    const [me, other] = [number(), number()];
    const word = me.slice(4);
    artisan('hq:add', me, `Zanele ${word}`);
    artisan('hq:add', other, 'Sipho Nkosi', 'hq-support');
    artisan('demo:watch', me, other, `--about=${me}`);
    await signIn(page, me);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /^HQ/ }).click();

    await page.goto('/hq/cells');
    await expect(page.getByRole('heading', { name: 'The next centre' })).toBeVisible();
    await page.getByText('Why not the others?').click();
    await expect(page.getByText('only for made-up centres')).toBeVisible();
    await expect(page.getByText(/Full in about 9 weeks/)).toBeVisible();
    await expect(page.getByText('Only for Mountain Hospitals', { exact: true })).toBeVisible();
    await looksRight(page, 'cells-all');
    // There are centres in this cell, so it cannot be promised to one group.
    await page.getByRole('button', { name: 'Only for one group' }).click();
    await page.getByLabel(/^Name of the group/).fill('Valley Hospitals');
    await page.getByLabel('Why, and where is the contract?').fill('Contract of today');
    await page.getByRole('button', { name: 'Save it' }).click();
    await expect(page.getByRole('alert').first()).toContainText('Only an empty cell can become the cell of one group');
    await page.goto('/hq?new=1');
    await page.getByLabel('Does it belong to a group with its own cell?').selectOption('Mountain Hospitals');
    await expect(page.getByText('Better in Mountain Hospitals')).toBeVisible();
    await looksRight(page, 'centre-group');
    await page.goto('/hq/cells');

    // A cell of its own, so that no other test ticks the same step.
    const cell = `za-${word}`;
    await page.getByRole('button', { name: 'Add a cell' }).click();
    await page.getByLabel(/^Name for people/).fill(`Polokwane ${word}`);
    await page.getByLabel(/^Short name/).fill(cell);
    await page.getByLabel(/^Address/).fill(`https://${cell}.example`);
    await page.getByRole('button', { name: 'Add it' }).click();
    await expect(done(page)).toContainText('It is on the list');
    await page.getByRole('button', { name: `Setup: Polokwane ${word}` }).click();
    await expect(page.getByRole('heading', { name: /^Next: Servers/ })).toBeVisible();
    await expect(page.getByTestId('setup-command')).toContainText(`cell:setup ${cell}`);
    await page.getByRole('button', { name: /^It is done: Servers/ }).click();
    await page.getByRole('button', { name: 'Tick it' }).click();
    await expect(page.getByText('Say in a few words what was done', { exact: false })).toBeVisible();
    await page.getByLabel('What was done, and where is it written?').fill('Running since Monday, offer 12');
    await page.getByRole('button', { name: 'Tick it' }).click();
    await expect(done(page)).toContainText('Ticked');
    await expect(page.getByRole('heading', { name: 'Next: An address with https' })).toBeVisible();
    await page.getByRole('button', { name: /^It is done: Two people say yes/ }).click();
    await page.getByLabel('What was done, and where is it written?').fill('Both said yes');
    await page.getByRole('button', { name: 'Tick it' }).click();
    await expect(page.getByText('First: An address with https.')).toBeVisible();
    await page.goto('/hq/cells/za-3/setup');
    await expect(page.getByRole('heading', { name: 'Next: Watched from outside' })).toBeVisible();
    await looksRight(page, 'cell-setup');

    await page.goto('/hq/room');
    await page.getByRole('button', { name: `Set the limit: Polokwane ${word}` }).click();
    await page.getByLabel(/^A month may cost/).fill('1000');
    await page.getByLabel('Who decided it, and when?').fill('The owner, today');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await page.getByRole('button', { name: 'Write down a bill' }).click();
    await page.getByLabel('For which cell?').selectOption(cell);
    await page.getByLabel('Amount without VAT').fill('850');
    await page.getByLabel('Which bill is it?').fill(`Bill ${word}`);
    await page.getByRole('button', { name: 'Save the bill' }).click();
    await expect(done(page)).toContainText('The bill is written down');
    const mine = page.getByRole('listitem').filter({ hasText: `Polokwane ${word}` }).filter({ hasText: 'The owner, today' });
    await expect(mine).toContainText('85 percent');
    await expect(mine).toContainText('Nearly reached');
    await looksRight(page, 'costs');
    await page.getByRole('button', { name: `Take back: Bill ${word}` }).first().click();
    await page.getByLabel('What was wrong?').fill('It was for another month');
    await page.getByRole('button', { name: 'Take it back' }).click();
    await expect(done(page)).toContainText('Taken back');
    await expect(mine).toContainText('0 percent');

    // Taken off again, so that the page of the other tests stays short.
    await page.goto('/hq/cells');
    await page.getByRole('button', { name: `Take off the list: Polokwane ${word}` }).click();
    await page.getByLabel('Why?').fill('Only a test');
    await page.getByRole('button', { name: 'Take it off the list' }).click();
    await expect(done(page)).toContainText('Taken off the list');
});
