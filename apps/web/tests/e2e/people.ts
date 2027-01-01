import { execFileSync } from 'node:child_process';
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
    await page.getByRole('button', { name: 'Use a code' }).click();
    const code = await page.getByTestId('code').innerText();
    if (shots) await looksRight(page, 'sign-in-code');
    await page.getByLabel('Code', { exact: true }).fill(code);
    await page.getByRole('button', { name: 'Sign in' }).click();
}

export async function setUpSecondStep(page: Page, shots = false) {
    // A password is offered first. The app is enough for everybody, also for HQ and owners.
    const app = page.getByRole('button', { name: 'Authenticator app' });
    await expect(app.or(page.getByTestId('secret'))).toBeVisible();
    if (await app.isVisible()) await app.click();
    const secret = await page.getByTestId('secret').innerText();
    if (shots) await looksRight(page, 'second-step');
    await page.getByLabel('Code from the app').fill(appCode(secret));
    await page.getByRole('button', { name: 'Connect the app' }).click();
    await expect(page.getByRole('heading', { name: 'Keep these codes safe' })).toBeVisible();
    if (shots) await looksRight(page, 'recovery-codes');
    await page.getByRole('button', { name: 'I have saved them' }).click();
    return secret;
}

/**
 * A second person with an own browser. What goes wrong between this browser and the program is written into the log:
 * now and then a tap of somebody without an account changed nothing on the page (pharmacy, December 2026), and nobody could say why.
 */
export async function someone(browser: Browser): Promise<Page> {
    const page = await (await browser.newContext({ ...test.info().project.use })).newPage();
    const say = (words: string) => console.log(`[second browser] ${words}`);
    page.on('response', (r) => { if (r.status() >= 400) say(`${r.request().method()} ${new URL(r.url()).pathname} answered ${r.status()}`); });
    page.on('requestfailed', (r) => { if (r.method() !== 'GET') say(`${r.method()} ${new URL(r.url()).pathname} did not arrive: ${r.failure()?.errorText}`); });
    page.on('pageerror', (e) => say(`the page broke: ${e.message.slice(0, 200)}`));
    return page;
}
/** The message after a step. A counter in a form (an output) is a status too, but no message. */
export const done = (page: Page) => page.locator('[role="status"]').filter({ hasText: /\S/ }).filter({ visible: true });
/** On a phone the last menus are behind More. */
export async function menu(page: Page, name: string) {
    const loose = page.getByRole('navigation').getByRole('button', { name }).filter({ visible: true });
    // "Safety" is not "Safety review". A number in front of it says how much waits.
    const exact = page.getByRole('navigation').getByRole('button', { name: new RegExp(`^(\\d+\\+?\\s*)?${name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}$`) }).filter({ visible: true });
    const item = exact.or(loose).first();
    const more = page.getByRole('button', { name: 'More', exact: true });
    await expect(item.or(more).first()).toBeVisible();
    // A page that is still on its way closes the sheet again. Then a person taps More once more, and so do we.
    await expect(async () => {
        if (!(await loose.count()) && (await more.isVisible())) await more.click();
        await ((await exact.count()) > 0 ? exact : loose).click({ timeout: 3000 });
    }).toPass({ timeout: 20_000 });
}

/** The desk of the demo centre makes a code, so a patient can connect a file. */
export async function codeOf(browser: Browser, centre: string, patient: string) {
    const phone = number();
    execFileSync('php', ['artisan', 'demo:centre', phone, centre]);
    const desk = await someone(browser);
    await signIn(desk, phone);
    await desk.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(desk);
    await desk.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(desk, 'Patients');
    await desk.getByRole('button', { name: `Open the file of ${patient}` }).filter({ visible: true }).first().click();
    await desk.getByRole('button', { name: 'Show in the app of the patient' }).click();
    const code = await desk.getByTestId('app-code').innerText();
    await desk.close();
    return code;
}

/** A made-up blood test on paper, as big as a photo of a phone. */
export function paper(path: string) {
    execFileSync('php', ['-r', `$p = imagecreatetruecolor(1800, 2400); imagefill($p, 0, 0, imagecolorallocate($p, 246, 243, 236)); $dark = imagecolorallocate($p, 30, 36, 60); $grey = imagecolorallocate($p, 150, 156, 172);
        $words = imagecreatetruecolor(360, 480); imagefill($words, 0, 0, imagecolorallocate($words, 246, 243, 236)); $ink = imagecolorallocate($words, 30, 36, 60);
        foreach (['DEMO LABORATORY', '', 'Blood test, 12 December 2026', 'Sipho Khumalo', '', 'Sugar (HbA1c)     7.1 %', 'Cholesterol       4.9 mmol/l', 'Haemoglobin      14.2 g/dl', 'Creatinine       82 umol/l', '', 'Not a real result'] as $i => $line) imagestring($words, 5, 28, 40 + $i * 34, $line, $ink);
        imagecopyresampled($p, $words, 0, 0, 0, 0, 1800, 2400, 360, 480); imagejpeg($p, $argv[1], 88);`, path]);
    return path;
}

/** The demo has visits at fixed times of the day. Whoever tests "available now" needs a diary that is free now, at any hour. */
export const freeNow = (centre: string) => execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => App\\Diary\\Visit::query()->where('starts_at', '<', now()->addMinutes(45))->where('ends_at', '>', now())->update(['state' => 'cancelled']));`]);
/** A drawing of boxes on a floor: a photo of a place, with nobody on it. */
export function boxes(path: string) {
    execFileSync('php', ['-r', '$p = imagecreatetruecolor(1600, 1100); imagefill($p, 0, 0, imagecolorallocate($p, 226, 234, 240)); imagefilledrectangle($p, 0, 780, 1600, 1100, imagecolorallocate($p, 168, 156, 142)); $box = imagecolorallocate($p, 196, 150, 96); $tape = imagecolorallocate($p, 226, 196, 150); foreach ([[200, 700], [520, 640], [980, 760]] as [$x, $y]) { imagefilledrectangle($p, $x, $y, $x + 260, $y + 240, $box); imagefilledrectangle($p, $x + 110, $y, $x + 150, $y + 240, $tape); } imagejpeg($p, $argv[1], 88);', path]);
    return path;
}

/**
 * Loads a page again and waits until it rests. Inertia puts the old scroll position back a moment after the page is drawn,
 * and a click in that moment can miss its button (likely the cause of clicks without effect in CI, seen 29 December 2026).
 */
export async function again(page: Page) {
    await page.reload();
    let last = -1;
    await expect(async () => { const y = await page.evaluate(() => window.scrollY); const same = y === last; last = y; expect(same).toBe(true); }).toPass({ intervals: [150, 150, 150], timeout: 5000 });
}
