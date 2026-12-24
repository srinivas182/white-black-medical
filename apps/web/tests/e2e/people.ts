import { createHmac, randomInt } from 'node:crypto';
import { expect, test, type Browser, type Page } from '@playwright/test';
import { fits, usable } from './checks';

export const number = () => `08${randomInt(10_000_000, 99_999_999)}`;

/** The same sum an authenticator app does. */
export function appCode(secret: string): string {
    const bits = [...secret.replace(/\s/g, '')].map((c) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(c).toString(2).padStart(5, '0')).join('');
    const key = Buffer.from((bits.match(/.{8}/g) ?? []).map((b) => Number.parseInt(b, 2)));
    const step = Buffer.alloc(8);
    step.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30_000)));
    const hash = createHmac('sha1', key).update(step).digest();
    const at = hash[19]! & 15;
    return String((hash.readUInt32BE(at) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

export async function looksRight(page: Page, name: string) {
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

export async function signIn(page: Page, phone: string, shots = false) {
    await page.goto('/sign-in');
    if (shots) await looksRight(page, 'sign-in');
    await page.getByLabel('Phone number').fill(phone);
    await page.getByRole('button', { name: 'Send me a code' }).click();
    const code = await page.getByTestId('code').innerText();
    if (shots) await looksRight(page, 'sign-in-code');
    await page.getByLabel('Code', { exact: true }).fill(code);
    await page.getByRole('button', { name: 'Sign in' }).click();
}

export async function setUpSecondStep(page: Page, shots = false) {
    const secret = await page.getByTestId('secret').innerText();
    if (shots) await looksRight(page, 'second-step');
    await page.getByLabel('Code from the app').fill(appCode(secret));
    await page.getByRole('button', { name: 'Turn on the second step' }).click();
    await expect(page.getByRole('heading', { name: 'Keep these codes safe' })).toBeVisible();
    if (shots) await looksRight(page, 'recovery-codes');
    await page.getByRole('button', { name: 'I have saved them' }).click();
}

export const someone = async (browser: Browser) => (await browser.newContext({ ...test.info().project.use })).newPage();
export const done = (page: Page) => page.getByRole('status').filter({ hasText: /\S/ });
/** On a phone the last menus are behind More. */
export async function menu(page: Page, name: string) {
    const item = page.getByRole('navigation').getByRole('button', { name }).filter({ visible: true });
    const more = page.getByRole('button', { name: 'More', exact: true });
    await expect(item.or(more).first()).toBeVisible();
    if (!(await item.count()) && (await more.isVisible())) await more.click();
    await item.click();
}
