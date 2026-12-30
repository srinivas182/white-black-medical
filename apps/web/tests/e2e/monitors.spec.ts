import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

async function come(page: Page, phone: string, place: string) {
    await signIn(page, phone);
    const door = page.getByRole('button', { name: new RegExp(place) });
    await door.click();
    await setUpSecondStep(page);
    await door.click();
}

test('numbers from a monitor: a gap, a wrong one, by hand, and the list of monitors', async ({ page }) => {
    test.setTimeout(300_000);
    const [desk, boss] = [number(), number()];
    const centre = `Hillside ${desk.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', number(), centre, `--beds=${desk}`, `--coming=${number()}`, `--operations=${number()}`, '--shelf', '--cases=', '--theatre', `--theatre-stock=${boss}`, '--monitors']);

    await come(page, boss, centre);
    await page.goto('/centre/theatre');
    await page.getByRole('row', { name: /at the hip/ }).or(page.getByRole('listitem').filter({ hasText: 'at the hip' })).getByRole('button', { name: /^Open/ }).click();
    await page.getByRole('button', { name: 'Numbers', exact: true }).click();
    await expect(page.getByText('This page has no alarm.')).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Over time' })).toBeVisible();
    await expect(page.getByText('Example: the clip had fallen off')).toBeVisible();
    await looksRight(page, 'numbers-file');
    await page.getByRole('button', { name: 'Over time: show table' }).click();
    await expect(page.getByRole('region', { name: 'All numbers' })).toBeVisible();
    await page.getByRole('button', { name: 'Over time: show chart' }).click();

    // By hand.
    await page.getByRole('button', { name: 'Write by hand' }).click();
    await page.getByLabel(/^Pulse/).fill('74');
    await page.getByLabel(/^Blood pressure, upper/).fill('60');
    await page.getByLabel(/^Blood pressure, lower/).fill('70');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('The lower one is higher than the upper one.')).toBeVisible();
    await page.getByLabel(/^Blood pressure, upper/).fill('116');
    await looksRight(page, 'numbers-type');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('It stands there as typed');

    // Another monitor, which still stands at nobody: connect, and end again.
    await page.getByRole('button', { name: 'One more monitor' }).click();
    await looksRight(page, 'numbers-connect');
    await page.getByRole('button', { name: 'Connect Monitor 3, Theatre 2' }).click();
    await expect(done(page)).toContainText('compare them with the screen');
    await expect(page.getByRole('heading', { name: 'Compare both screens' })).toBeVisible();
    await page.getByRole('button', { name: 'End the connection of Monitor 3' }).click();
    await page.getByRole('button', { name: 'End it now' }).click();
    await expect(done(page)).toContainText('Not connected any more');

    // Seven minutes without a number, as the server would say it. Nobody waits that long in a test.
    await page.route('**/numbers', async (route) => {
        const answer = await route.fetch();
        const body = await answer.json() as { props: { file: { links: { till: string | null; quiet: number | null }[] } } };
        body.props.file.links.forEach((l) => { if (!l.till) l.quiet = 7; });
        await route.fulfill({ response: answer, json: body });
    });
    await page.getByRole('button', { name: 'The operation' }).click();
    await page.getByRole('button', { name: 'Numbers', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Nothing has come for 7 minutes' })).toBeVisible();
    await looksRight(page, 'numbers-quiet');
    await page.unroute('**/numbers');

    // The list: a code that nobody has explained, and a new monitor with its key.
    await page.goto('/centre/theatre/monitors');
    await expect(page.getByText('One code needs you:')).toBeVisible();
    await looksRight(page, 'monitors-list');
    await page.getByRole('button', { name: 'Codes of Monitor 2' }).click();
    await page.getByLabel('Means').last().selectOption('breaths');
    await page.getByRole('button', { name: 'Save the codes' }).click();
    await expect(page.getByText('Compare each line with the screen of the monitor, then tick the box.')).toBeVisible();
    await looksRight(page, 'monitors-codes');
    await page.getByRole('checkbox').check();
    await page.getByRole('button', { name: 'Save the codes' }).click();
    await expect(done(page)).toContainText('It counts from the next number on');
    await page.getByRole('button', { name: 'Add a monitor' }).click();
    await page.getByLabel(/^Name/).fill('Monitor 4');
    await page.getByLabel(/^Room/).fill('Theatre 3');
    await page.getByRole('button', { name: 'Save', exact: true }).click();
    await expect(done(page)).toContainText('Now make its key');
    await page.getByRole('button', { name: 'Make the key for Monitor 4' }).click();
    const settings = JSON.parse(await page.getByTestId('monitor-settings').innerText()) as { address: string; key: string; every: number };
    expect(settings.key).toHaveLength(64);
    const answer = await page.request.post(settings.address, { headers: { Authorization: `Bearer ${settings.key}` }, data: { now: new Date().toISOString(), said: [] } });
    expect(await answer.json()).toEqual({ got: true, every: 60 });
    await looksRight(page, 'monitors-key');
});
