import { execFileSync } from 'node:child_process';
import { createHmac, randomInt } from 'node:crypto';
import { expect, test, type Browser, type Page } from '@playwright/test';
import { fits, usable } from './checks';

const number = () => `08${randomInt(10_000_000, 99_999_999)}`;

/** The same sum an authenticator app does. */
function appCode(secret: string): string {
    const bits = [...secret.replace(/\s/g, '')].map((c) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(c).toString(2).padStart(5, '0')).join('');
    const key = Buffer.from((bits.match(/.{8}/g) ?? []).map((b) => Number.parseInt(b, 2)));
    const step = Buffer.alloc(8);
    step.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30_000)));
    const hash = createHmac('sha1', key).update(step).digest();
    const at = hash[19]! & 15;
    return String((hash.readUInt32BE(at) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

async function looksRight(page: Page, name: string) {
    await fits(page);
    await usable(page);
    if (process.env.SHOTS) {
        const size = page.viewportSize()!;
        const height = await page.evaluate(() => Math.max(document.documentElement.scrollHeight, window.innerHeight));
        await page.setViewportSize({ width: size.width, height });
        await page.waitForTimeout(250);
        await page.screenshot({ path: `${process.env.SHOTS}/${name}-${test.info().project.name}.png` });
        await page.setViewportSize(size);
    }
}

async function signIn(page: Page, phone: string, shots = false) {
    await page.goto('/sign-in');
    if (shots) await looksRight(page, 'sign-in');
    await page.getByLabel('Phone number').fill(phone);
    await page.getByRole('button', { name: 'Send me a code' }).click();
    const code = await page.getByTestId('code').innerText();
    if (shots) await looksRight(page, 'sign-in-code');
    await page.getByLabel('Code', { exact: true }).fill(code);
    await page.getByRole('button', { name: 'Sign in' }).click();
}

async function setUpSecondStep(page: Page, shots = false) {
    const secret = await page.getByTestId('secret').innerText();
    if (shots) await looksRight(page, 'second-step');
    await page.getByLabel('Code from the app').fill(appCode(secret));
    await page.getByRole('button', { name: 'Turn on the second step' }).click();
    await expect(page.getByRole('heading', { name: 'Keep these codes safe' })).toBeVisible();
    if (shots) await looksRight(page, 'recovery-codes');
    await page.getByRole('button', { name: 'I have saved them' }).click();
}

const someone = async (browser: Browser) => (await browser.newContext({ ...test.info().project.use })).newPage();
const done = (page: Page) => page.getByRole('status').filter({ hasText: /\S/ });
const menu = (page: Page, name: string) => page.getByRole('navigation').getByRole('button', { name }).filter({ visible: true }).click();

test('HQ opens a centre, the owner invites a nurse, and access ends at once', async ({ browser }) => {
    test.setTimeout(90_000);
    const [hqPhone, ownerPhone, nursePhone] = [number(), number(), number()];
    const centre = `Khanya Family Practice ${randomInt(1000, 9999)}`;
    execFileSync('php', ['artisan', 'hq:add', hqPhone, 'Lindiwe Maseko']);

    const hq = await someone(browser);
    await signIn(hq, hqPhone, true);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(hq, true);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await menu(hq, 'New');
    await hq.getByLabel('Name of the centre').fill(centre);
    await hq.getByLabel('Name of the owner').fill('Dr Khanya Mbeki');
    await hq.getByLabel('Phone of the owner').fill('12');
    await hq.getByRole('button', { name: 'Open this centre' }).click();
    await expect(hq.getByRole('alert').filter({ hasText: 'Check the number' })).toBeVisible();
    await looksRight(hq, 'hq-new-centre');
    await hq.getByLabel('Phone of the owner').fill(ownerPhone);
    await hq.getByRole('button', { name: 'Open this centre' }).click();
    await expect(done(hq)).toContainText(`${centre} is open`);
    await looksRight(hq, 'hq-centres');

    const owner = await someone(browser);
    await signIn(owner, ownerPhone);
    await looksRight(owner, 'places');
    await owner.getByRole('button', { name: centre }).click();
    await setUpSecondStep(owner);
    await owner.getByRole('button', { name: centre }).click();
    await expect(owner.getByRole('heading', { name: 'Good to see you, Khanya' })).toBeVisible();
    await owner.getByRole('button', { name: 'Invite someone' }).click();
    await owner.getByLabel('Name').fill('Thandi Radebe');
    await owner.getByLabel('Phone number').fill(nursePhone);
    await owner.getByLabel('Roles').fill('nurse');
    await owner.getByRole('button', { name: 'Nurse', exact: true }).click();
    await looksRight(owner, 'team-invite');
    await owner.getByRole('button', { name: 'Invite', exact: true }).click();
    await expect(done(owner)).toContainText('Thandi Radebe can sign in now');

    const nurse = await someone(browser);
    await signIn(nurse, nursePhone);
    await nurse.getByRole('button', { name: centre }).click();
    await setUpSecondStep(nurse);
    await nurse.getByRole('button', { name: centre }).click();
    await expect(nurse.getByRole('heading', { name: 'Good to see you, Thandi' })).toBeVisible();
    await expect(nurse.getByRole('button', { name: 'Team' })).toHaveCount(0);
    await looksRight(nurse, 'nurse-home');

    await menu(owner, 'My day');
    await expect(owner.getByText('Nurse').first()).toBeVisible();
    await looksRight(owner, 'centre-home');
    await menu(owner, 'Activity');
    await expect(owner.getByText('invited Thandi Radebe as Nurse')).toBeVisible();
    await looksRight(owner, 'activity');
    await menu(owner, 'Team');
    await looksRight(owner, 'team');
    await owner.getByRole('button', { name: 'Stop access of Thandi Radebe' }).filter({ visible: true }).click();
    await owner.getByRole('button', { name: 'Yes, stop' }).filter({ visible: true }).click();
    await expect(done(owner)).toContainText('Access of Thandi Radebe is stopped');

    // Without a place to work she lands on her own page, not in the centre.
    await nurse.goto('/centre');
    await expect(nurse).toHaveURL(/\/me$/);
    await Promise.all([hq, owner, nurse].map((p) => p.context().close()));
});

test('a patient signs in and adds a child', async ({ page }) => {
    await signIn(page, number());
    await expect(page.getByRole('heading', { name: 'Tell us who you are' })).toBeVisible();
    await page.getByRole('button', { name: 'Save this person' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'Type the first name.' })).toBeVisible();
    await looksRight(page, 'me-first');
    const fill = async (first: string, date: string) => {
        await page.getByLabel('First name').fill(first);
        await page.getByLabel('Last name').fill('Khumalo');
        await page.getByLabel('Birth date').fill(date);
        await page.getByRole('button', { name: 'Save this person' }).click();
    };
    await fill('Lerato', '1992-03-14');
    await expect(done(page)).toContainText('Lerato is added');
    await page.getByRole('button', { name: 'Add a person' }).click();
    await fill('Amo', '2020-05-02');
    await expect(page.getByText('Amo Khumalo')).toBeVisible();
    await looksRight(page, 'me');
    await page.getByRole('button', { name: 'Larger text' }).click();
    await fits(page);
});
