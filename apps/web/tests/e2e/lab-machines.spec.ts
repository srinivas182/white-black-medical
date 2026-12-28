import { execFileSync, spawn } from 'node:child_process';
import { mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
const program = resolve(process.cwd(), '../machine-link');

async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await expect(page.getByRole('navigation').first()).toBeVisible();
}

test('a made-up machine sends through the real small program, a person confirms, and a second one releases', async ({ page: owner, browser }, info) => {
    test.setTimeout(300_000);
    const [boss, phone] = [number(), number()];
    const centre = `Senders ${boss.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', boss, centre, `--results=${phone}`, '--machines']);
    const tech = await someone(browser);
    await enter(tech, phone, centre);
    await menu(tech, 'Laboratory');
    await expect(tech.getByText(/Urine reader is silent since/)).toBeVisible();
    // The tube of Karabo waits for the counter, and nothing has come for it yet.
    await press(tech, 'All');
    await press(tech, 'Open Blood count of Karabo Mahlangu');
    await expect(tech.getByRole('heading', { name: 'Blood count', level: 2 })).toBeVisible();
    const code = ((await tech.locator('section.hero').innerText()).match(/[A-Z0-9]{5}-[A-Z0-9]{5}/)?.[0] ?? '').replace('-', '');
    expect(code).toHaveLength(10);
    await press(tech, 'Laboratory');
    await press(tech, 'Sent by machines');
    await expect(tech.getByText('Without typing')).toBeVisible();
    await looksRight(tech, 'talk-board');

    // The control first: the machine sent it, the person makes the check.
    await press(tech, 'Make the check');
    await expect(done(tech)).toContainText('The machine is right');
    await press(tech, 'Confirm Kidney and salts of Andries Fourie');
    await expect(done(tech)).toContainText('Confirmed');
    // A sign of the machine wants a look.
    await press(tech, 'Confirm Sugar of Zodwa Sibiya');
    await expect(tech.getByText('Look at what stands above, then tick the box.')).toBeVisible();
    const sugar = tech.getByRole('listitem').filter({ has: tech.getByRole('heading', { name: 'Sugar' }), hasText: 'Zodwa' });
    await sugar.getByLabel('I looked at the machine and the tube').check();
    await press(tech, 'Confirm Sugar of Zodwa Sibiya');
    await expect(done(tech)).toContainText('Confirmed');
    // A tube that nobody knows can only be put away.
    await expect(tech.getByRole('button', { name: 'Confirm tube 7KQ2' })).toHaveCount(0);
    await press(tech, 'Put tube 7KQ2 away');
    await tech.getByLabel('Why is it not used?').fill('A tube for training');
    await press(tech, 'Put it away');
    await expect(done(tech)).toContainText('Put away');

    // The owner makes a new key and gives the settings to the program.
    await enter(owner, boss, centre);
    await owner.goto('/centre/bench/machines');
    await press(owner, 'How Blood cell counter sends');
    await expect(owner.getByRole('heading', { name: '3. What its codes mean here' })).toBeVisible();
    await press(owner, 'Save the codes');
    await expect(owner.getByText('Choose for each line what it means, or leave the line out.')).toBeVisible();
    await owner.getByLabel('Means here').last().selectOption({ label: 'Not used here' });
    await owner.getByLabel(/^I compared each line/).check();
    await looksRight(owner, 'talk-link');
    await press(owner, 'Save the codes');
    await expect(done(owner)).toContainText('Saved');
    await press(owner, 'New key');
    await press(owner, 'Make a new key now');
    const settings = JSON.parse(await owner.getByTestId('machine-settings').innerText()) as { address: string; machines: { listen: number }[] };
    settings.address = new URL(new URL(settings.address).pathname, owner.url()).toString();
    const port = 20_000 + Math.floor(Math.random() * 20_000);
    settings.machines[0]!.listen = port;
    const folder = mkdtempSync(join(tmpdir(), 'beside-'));
    writeFileSync(join(folder, 'settings.json'), JSON.stringify(settings));
    const beside = spawn('node', [join(program, 'link.mjs'), join(folder, 'settings.json')]);
    try {
        await new Promise<void>((go) => { beside.stdout.on('data', (d: Buffer) => { if (String(d).includes('listens on')) go(); }); });
        execFileSync('node', [join(program, 'machines.mjs'), 'hl7', String(port), code, 'HB', '13.4', 'g/dL', '', 'WC', '7.1', '10*9/L', '', 'PL', '260', '10*9/L', '']);
        const confirm = tech.getByRole('button', { name: 'Confirm Blood count of Karabo Mahlangu' });
        await expect(async () => { await tech.reload(); await expect(confirm).toBeVisible({ timeout: 2000 }); }).toPass({ timeout: 30_000 });
        await confirm.click();
        await expect(done(tech)).toContainText('Confirmed');
    } finally { beside.kill(); }

    // The second person sees that a colleague typed something else than the machine sent.
    await owner.goto('/centre/bench');
    await press(owner, 'All');
    await press(owner, 'Open Sugar of Karabo Mahlangu');
    await expect(owner.getByText('The machine sent something else.')).toBeVisible();
    await looksRight(owner, 'talk-compare');
    await owner.goto('/centre/bench');
    await press(owner, 'All');
    await press(owner, 'Open Blood count of Karabo Mahlangu');
    await expect(owner.getByText('The values are the same as the machine sent.')).toBeVisible();
    await owner.getByLabel('Name, tube and values are the same as on the machine').check();
    await press(owner, 'Release it');
    await expect(done(owner)).toContainText('Released');
    expect(info.errors).toHaveLength(0);
});
