import { mkdirSync, writeFileSync } from 'node:fs';
import { expect, test, type Browser, type Locator, type Page, type Request } from '@playwright/test';
import book from '../../../../../packages/domain/demo-people.json' with { type: 'json' };
import { fits } from '../../e2e/checks';

/**
 * The stories of the guide for testers. Each step says what a person does and sees, and does it. The PDF takes only steps that were done here,
 * on the real address of the test system. Without SHOTS it makes no pictures.
 */
export const robot = process.env.ROBOT ?? '';
const shots = process.env.GUIDE ?? '';
/** How many questions to the server have no answer yet. */
const open = new WeakMap<Page, Set<Request>>();
const count = (page: Page) => {
    const now = new Set<Request>();
    open.set(page, now);
    page.on('request', (r) => { if (['xhr', 'fetch'].includes(r.resourceType())) now.add(r); });
    page.on('requestfinished', (r) => now.delete(r));
    page.on('requestfailed', (r) => now.delete(r));
};
/** Nobody taps while the page is still on its way. On a slow line two taps at once would take the answer of the first one away. */
const calm = async (page: Page) => {
    for (let quiet = 0, t = 0; quiet < 3 && t < 120; t++) {
        quiet = (open.get(page)?.size ?? 0) === 0 ? quiet + 1 : 0;
        await page.waitForTimeout(50);
    }
};
export const press = async (page: Page, name: string | RegExp) => { await calm(page); await page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click(); };
/** The message after a step. */
/** Who should read the posts? A phone has one field for it, a computer has buttons. */
export const pick = async (page: Page, name: string) => { const at = page.getByLabel('Who should read it?').filter({ visible: true }); await ((await at.evaluate((e) => e.tagName)) === 'SELECT' ? at.selectOption({ label: name }) : at.getByRole('button', { name, exact: true }).click()); await expect(page.getByRole('list', { name: `Posts: ${name}` })).toBeVisible(); };
export const done = (page: Page) => page.locator('[role="status"]').filter({ hasText: /\S/ }).filter({ visible: true });
export const no = (page: Page, words: string) => expect(page.getByRole('alert').filter({ hasText: words }).first()).toBeVisible();
export const inDays = (n: number) => new Date(Date.now() + 2 * 3_600_000 + n * 86_400_000).toISOString().slice(0, 10);
/** Different in each run, so two runs do not meet. */
export const stamp = () => String(Math.floor(Date.now() / 1000) % 1_000_000).padStart(6, '0');

/** On a phone and on a computer the same words. */
export async function menu(page: Page, name: string) {
    const item = page.getByRole('navigation').getByRole('button', { name: new RegExp(`^(\\d+\\+?\\s*)?${name}$`) }).filter({ visible: true }).first();
    const more = page.getByRole('button', { name: 'More', exact: true }).filter({ visible: true });
    const from = new URL(page.url()).pathname;
    await expect(item.or(more).first()).toBeVisible();
    await expect(async () => {
        if (!(await item.isVisible())) await more.first().click({ timeout: 3000 });
        await item.click({ timeout: 3000 });
        // On a phone the sheet closes, and the new page has come.
        await expect.poll(async () => (await item.getAttribute('aria-current', { timeout: 300 }).catch(() => null)) === 'page' || (!(await item.isVisible()) && new URL(page.url()).pathname !== from), { timeout: 6000 }).toBe(true);
    }).toPass({ timeout: 25_000 });
    await page.waitForLoadState('networkidle');
}

interface Words { /** Who does it, as the role is called. */ who: string; title: string; do: string[]; see: string; /** A case that should be refused, or something to look at. */ also?: string[]; /** What the picture is about. */ look?: Locator }
export interface Step extends Omit<Words, 'look'> { no: string; picture: string | null; wide: boolean }
interface Story { n: number; title: string; goal: string; people: [string, string][]; /** Two sentences for a prospect. */ say: string; ask: string[] }

export class Guide {
    private steps: Step[] = [];

    constructor(private browser: Browser, private story: Story) {}

    /** A page of its own for each person, as on a device of their own. */
    async page(phone = false): Promise<Page> {
        const use = test.info().project.use;
        const page = await (await this.browser.newContext({ ...use, viewport: phone ? { width: 390, height: 844 } : { width: 1280, height: 800 }, deviceScaleFactor: shots ? 2 : 1, ...(phone ? { hasTouch: true, isMobile: true } : {}) })).newPage();
        count(page);
        page.on('response', (r) => { if (r.status() >= 500) console.log(`  broken: ${r.status()} ${new URL(r.url()).pathname}`); });
        page.on('pageerror', (e) => console.log(`  page error: ${e.message.slice(0, 200)}`));
        return page;
    }

    /** Signs in with the two last figures of the number. */
    async signIn(page: Page, end: string) {
        await page.goto('/sign-in');
        await page.getByLabel('Phone number').fill(`${book.robot}${end}`);
        await page.getByRole('button', { name: 'Use a code' }).click();
        await page.getByLabel('Code', { exact: true }).fill(robot);
        await page.getByRole('button', { name: 'Sign in' }).click();
        await page.waitForURL((u) => u.pathname !== '/sign-in', { timeout: 30_000 });
    }

    /** Signs in and opens a place. */
    async as(end: string, place?: string | RegExp, phone = false): Promise<Page> {
        const page = await this.page(phone);
        await this.signIn(page, end);
        if (place) await this.open(page, place);
        return page;
    }

    async open(page: Page, place: string | RegExp) {
        if (new URL(page.url()).pathname !== '/start') await page.goto('/start');
        await page.getByRole('listitem').getByRole('button', { name: place instanceof RegExp ? place : new RegExp(place) }).last().click();
        await page.waitForURL((u) => u.pathname !== '/start', { timeout: 30_000 });
        await expect(page.getByRole('navigation').first()).toBeVisible();
    }

    /** Everything new: nobody has touched these people before. Gives back the name of the place. */
    async fresh(place: 'centre' | 'lab' | 'hospital' | 'shop'): Promise<string> {
        const page = await this.as({ centre: '02', lab: '30', hospital: '40', shop: '60' }[place]);
        await page.goto('/start');
        await page.getByRole('button', { name: 'Test a story again' }).click();
        await page.getByRole('button', { name: { centre: 'Sunrise Medical Centre', lab: 'Bluegum Laboratory', hospital: 'Hillside Hospital', shop: 'Ubuntu Medical Supplies' }[place], exact: true }).click();
        const title = page.getByText(/is ready$/).first();
        const began = Date.now();
        page.on('requestfinished', (r) => { if (r.method() === 'POST') console.log(`  fresh ${place}: answered after ${Math.round((Date.now() - began) / 1000)} s`); });
        await expect(title).toBeVisible({ timeout: 120_000 }).catch(async (e) => { console.log(`  FRESH ${place} failed at ${page.url()}\n${(await page.locator('body').ariaSnapshot()).split('\n').map((l) => `  | ${l}`).slice(0, 60).join('\n')}`); throw e; });
        if (await page.getByText(/It needed a second try/).count()) console.log(`  fresh ${place}: ${await page.getByText(/It needed a second try/).first().innerText()}`);
        const name = (await title.innerText()).replace(' is ready', '');
        await page.context().close();
        return name;
    }

    async step(page: Page, words: Words, work: () => Promise<unknown>) {
        const no = `${this.story.n}.${this.steps.length + 1}`;
        await test.step(`${no} ${words.title}`, async () => {
            // Only made-up people stand on these pages, so a failure may say what was on the screen.
            try { await work(); } catch (e) { console.log(`  STEP ${no} failed at ${new URL(page.url()).pathname}\n${(await page.locator('main').first().ariaSnapshot({ timeout: 5000 }).catch(() => '')).split('\n').slice(0, 170).map((l) => `  | ${l.slice(0, 150)}`).join('\n')}`); throw e; }
            await calm(page);
            await fits(page);
            let picture: string | null = null;
            if (shots) {
                mkdirSync(shots, { recursive: true });
                if (words.look) await words.look.first().evaluate((e) => { e.scrollIntoView({ block: 'center' }); (e as HTMLElement).style.outline = '4px solid #e0218a'; (e as HTMLElement).style.outlineOffset = '4px'; }).catch(() => undefined);
                await page.waitForTimeout(350);
                // In the guide a place has its plain name, as the team sees it.
                await page.evaluate(() => {
                    const walk = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
                    const kept: [Text, string][] = [];
                    for (let n = walk.nextNode() as Text | null; n; n = walk.nextNode() as Text | null) if (/ Robot\b/.test(n.data)) { kept.push([n, n.data]); n.data = n.data.replace(/ Robot(, round \d+)?/g, ''); }
                    (window as unknown as { back: () => void }).back = () => kept.forEach(([t, was]) => { t.data = was; });
                });
                picture = `${no}.jpg`;
                await page.screenshot({ path: `${shots}/${picture}`, type: 'jpeg', quality: 82 });
                await page.evaluate(() => (window as unknown as { back: () => void }).back());
                if (words.look) await words.look.first().evaluate((e) => { (e as HTMLElement).style.outline = ''; }).catch(() => undefined);
            }
            const { look: _, ...rest } = words;
            this.steps.push({ ...rest, no, picture, wide: (page.viewportSize()?.width ?? 0) > 600 });
            console.log(`  STEP ${no} ok: ${words.title}`);
        });
    }

    end() {
        if (shots) writeFileSync(`${shots}/story-${String(this.story.n).padStart(2, '0')}.json`, JSON.stringify({ ...this.story, steps: this.steps }, null, 1));
        console.log(`  STORY ${this.story.n} ok, ${this.steps.length} steps`);
    }
}

export const number = (end: string) => `${book.robot}${end}`;

/** Requests that an earlier run left open get a no. A phone number has one open request at a time. */
export async function tidy(g: Guide) {
    const hq = await g.as('05', /^HQ/);
    await menu(hq, 'Requests');
    const left = hq.getByRole('button', { name: /^Open the request of (New (Hospital|Medical centre|Solo GP)|Quick Clinic) \d{6}$/ }).filter({ visible: true });
    for (let i = 0; i < 40; i++) {
        await calm(hq);
        if (!(await left.count())) break;
        await left.first().click();
        await press(hq, 'Say no');
        await hq.getByLabel('Reason').fill('Left over from an earlier test.');
        await press(hq, 'Send this no');
        await expect(done(hq)).toContainText('You said no');
        await press(hq, 'All requests');
    }
    await hq.context().close();
}

/** Asks to join and says yes at HQ, without pictures: for stories that begin with a new place. */
export async function opened(g: Guide, kind: 'Hospital' | 'Medical centre' | 'Solo GP'): Promise<{ name: string; end: string }> {
    const end = String(84 + (Math.floor(Date.now() / 60_000) % 16));
    const name = `New ${kind} ${stamp()}`;
    // Also turns on all new functions of the test system.
    await g.fresh('lab');
    await tidy(g);
    const visitor = await g.page();
    await visitor.goto('/join');
    await visitor.getByRole('button', { name: kind, exact: true }).click();
    for (const [label, words] of [['Name of the practice or centre', name], ['Town or suburb', 'Soweto'], ['Practice number', '014 1234'], ['Your name', 'Dr Khanya Mbeki'], ['Your phone number', number(end)]] as const) await visitor.getByLabel(label).fill(words);
    await press(visitor, 'Send my request');
    await expect(visitor.getByRole('heading', { name: 'We have your request' })).toBeVisible();
    await visitor.context().close();
    const hq = await g.as('05', /^HQ/);
    await menu(hq, 'Requests');
    await press(hq, 'Show all');
    await hq.getByRole('button', { name: `Open the request of ${name}` }).filter({ visible: true }).click();
    for (const check of [/^Practice number is right/, /^It is really this person/, /^Agreement is signed/]) {
        await hq.getByRole('checkbox', { name: check }).click();
        await expect(hq.getByRole('checkbox', { name: check })).toBeChecked();
    }
    await press(hq, 'Yes, open the centre');
    await expect(done(hq)).toContainText(`${name} is open`);
    await hq.context().close();
    return { name, end };
}

/** Finds a patient by name and opens the file. */
export async function findFile(page: Page, name: string) {
    if (!page.url().endsWith('/centre/patients')) await menu(page, 'Patients');
    await page.getByLabel('Name, phone, ID or file number').fill(name.split(' ')[0]!);
    await press(page, 'Find');
    await expect(page.getByRole('heading', { name: /^Found for/ })).toBeVisible();
    await page.getByRole('button', { name: `Open the file of ${name}` }).filter({ visible: true }).first().click();
    await expect(page).toHaveURL(/\/centre\/patients\/[0-9a-f-]{36}/);
}

/** The page of a patient asks for the birth date once in each browser. */
export async function birth(page: Page, day: string) {
    const box = page.getByLabel('Your birth date');
    await expect(box.or(page.getByRole('navigation', { name: 'Main menu' }).first()).first()).toBeVisible();
    if (await box.isVisible()) { await box.fill(day); await press(page, 'Open'); await expect(box).toHaveCount(0); }
}
