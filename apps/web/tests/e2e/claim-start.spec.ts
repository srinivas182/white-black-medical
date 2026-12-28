import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

test('a claims person tries a check on old claims, a second person turns it on, and it warns', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, clerk] = [number(), number()];
    const centre = `First ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--claims=${clerk}`, '--link', '--answers', '--better'], { timeout: 180_000 });
    await signIn(page, clerk);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Claims');
    await page.getByRole('button', { name: 'Paid at the first try' }).click();
    await expect(page.getByRole('heading', { name: /of 100 are paid at the first try/ })).toBeVisible();
    await expect(page.getByTestId('check')).toHaveCount(3);
    await looksRight(page, 'start-better');

    await page.getByRole('button', { name: 'Write a check', exact: true }).first().click();
    await page.getByRole('button', { name: 'Try it on old claims' }).click();
    await expect(page.getByText('Write what to look at, 5 to 120 letters.')).toBeVisible();
    await page.getByLabel('Medical aid').selectOption({ index: 1 });
    await page.getByLabel('When does it warn?').selectOption({ label: 'It goes out late after the visit' });
    await page.getByLabel('Days after the visit').fill('2');
    await page.getByLabel('What has somebody to look at?').fill('Say why it is late');
    await looksRight(page, 'start-write');
    await page.getByRole('button', { name: 'Try it on old claims' }).click();
    await expect(done(page)).toContainText('It is written down');
    const mine = page.getByTestId('check').filter({ hasText: 'Say why it is late' });
    await expect(mine).toContainText('more than 2 days after the visit');
    await expect(mine.getByRole('button', { name: /^Turn it on/ })).toHaveCount(0);

    // The owner wrote the one about the letter. So the claims person may turn it on.
    await page.getByRole('button', { name: 'Turn it on: DEMO: Ask for the letter first' }).click();
    await expect(done(page)).toContainText('It warns from now on');
    await page.goto('/centre/claims');
    await page.getByRole('button', { name: /^Open the claim of Priya Naidoo/ }).filter({ visible: true }).first().click();
    await expect(page.getByText(/DEMO: Ask for the letter first/).first()).toBeVisible();
    await page.goto('/centre/claims/link');
    await expect(page.getByRole('heading', { name: 'Before your first real claim' })).toBeVisible();
    await looksRight(page, 'start-needs');

    // HQ: who can begin, and why the next one waits.
    const phone = number();
    execFileSync('php', ['artisan', 'hq:add', phone, 'Lindiwe Maseko', 'hq-super-admin']);
    execFileSync('php', ['artisan', 'demo:claims-live']);
    const hq = await (await browser.newContext({ ...test.info().project.use })).newPage();
    await signIn(hq, phone);
    await hq.getByRole('button', { name: /HQ/ }).first().click();
    await setUpSecondStep(hq);
    await hq.goto('/hq');
    await menu(hq, 'Claims links');
    await hq.getByRole('button', { name: 'Claims live' }).click();
    await expect(hq.getByRole('heading', { name: 'May the next centre begin?' })).toBeVisible();
    await looksRight(hq, 'start-live');
    const look = hq.getByTestId('look').filter({ hasText: 'Not paid in full at the first try' });
    await look.getByRole('button', { name: /^Decide|^Change/ }).click();
    await look.getByLabel(/^More than this is too much/).fill('5');
    await look.getByRole('button', { name: 'Write it down' }).click();
    await expect(look.getByText('Say who decided it, and when.')).toBeVisible();
    await look.getByLabel('Who decided it, and when?').fill('Invented for this test');
    await look.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(hq)).toContainText('Written down');
    await expect(look).toContainText('more than 5');
    // Whatever stands first: the next centre has to wait.
    await expect(hq.getByTestId('stops')).toBeVisible();
    await hq.context().close();
});
