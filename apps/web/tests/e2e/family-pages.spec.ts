import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

/**
 * Every page of patients and families, on the smallest phone, with our larger letters and with the letters of the phone at one and a half.
 * Whoever speaks to the phone says what stands on a button, so its name has to begin with or hold these words.
 */
async function reads(page: Page, path: string) {
    await page.goto(path);
    await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
    expect(new URL(page.url()).pathname).toBe(path.split('?')[0]);
    const wrong: string[] = [];
    for (const size of ['large', '150']) {
        await page.evaluate((s) => { document.documentElement.dataset.text = s === 'large' ? 'large' : 'normal'; document.documentElement.style.fontSize = s === 'large' ? '' : '150%'; }, size);
        wrong.push(...(await page.evaluate((s) => {
            const [out, width] = [[] as string[], window.innerWidth];
            if (document.documentElement.scrollWidth > width) out.push(`${s}: the page is ${document.documentElement.scrollWidth}px wide`);
            for (const el of document.querySelectorAll<HTMLElement>('main h1, main h2, main h3, main p, main button, main a, main input, main textarea, main select, main dd, main dt, main li')) { const r = el.getBoundingClientRect(); if (r.width > 0 && (r.right > width + 1 || r.left < -1)) out.push(`${s}: outside the screen: ${el.tagName} ${el.innerText.slice(0, 40)}`); }
            let last = 1;
            for (const h of document.querySelectorAll<HTMLElement>('main h1, main h2, main h3, main h4')) { const n = Number(h.tagName[1]); if (n > last + 1) out.push(`heading ${last} to ${n}: ${h.innerText.slice(0, 40)}`); last = n; }
            return out;
        }, size)));
    }
    const axe = await new AxeBuilder({ page }).options({ rules: { 'label-content-name-mismatch': { enabled: true } } }).analyze();
    wrong.push(...axe.violations.map((v) => `${v.id}: ${v.nodes.map((n) => n.target).join(' | ')}`));
    expect(wrong, path).toEqual([]);
}
/** A number that a centre knows is asked for the birth date once. */
async function door(page: Page, phone: string) {
    await page.goto('/me/visits');
    if (!page.url().includes('/me/door')) return;
    const born = execFileSync('php', ['artisan', 'tinker', '--execute', `echo App\\Identity\\Account::forPhone(App\\Identity\\Phone::from('${phone}'))->people()->oldest()->first()->birth_date;`]).toString().trim();
    await page.locator('#birth_date').fill(born);
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(page).not.toHaveURL(/door/);
}
/** The first thing in a list, as the page got it. */
const first = (page: Page, second: string) => page.evaluate((k) => {
    const look = (x: unknown): Record<string, string> | null => {
        if (Array.isArray(x)) { for (const y of x) { const f = look(y); if (f) return f; } return null; }
        if (x === null || typeof x !== 'object') return null;
        const o = x as Record<string, unknown>;
        return typeof o.link === 'string' && typeof o[k] === 'string' ? (o as Record<string, string>) : look(Object.values(o));
    };
    return look((JSON.parse(document.querySelector('script[data-page]')?.textContent ?? '{}') as { props?: { [k: string]: unknown } }).props);
}, second);

const walks: [string, (p: string) => string[], string[]][] = [
    ['somebody in hospital', (p) => ['--beds=', '--round=', '--nurse=', `--day=${p}`, '--home', '--medicines=', `--says=${p}`], ['/me', '/me?add', '/me/visits', '/me/book', '/me/passport', '/me/privacy', '/me/help', '/me/says', '/me/share', '/me/leave', '/me/care', '/me/systems', '/me/work', '/me/stay', '/me/stay/day', '/me/stay/home', '/me/stay/family', '/me/stay/medicines']],
    ['somebody who comes for an operation', (p) => ['--beds=', `--coming=${p}`, '--operations=', '--theatre', '--theatre-stock='], ['/me/stay', '/me/stay/operation', '/me/stay/implants']],
    ['the whole way through a hospital', (p) => ['--scripts', '--beds=', '--coming=', '--round=', '--nurse=', `--day=${p}`, '--hospital-app'], ['/me', '/me/stay/all']],
    ['somebody who went home', (p) => ['--beds=', '--round=', '--nurse=', `--day=${p}`, '--home', '--after'], ['/me/stay/home']],
    ['results', (p) => [`--letters=${p}`], ['/me/results', '/me/results/id']],
    ['bills', (p) => [`--money=${p}`, '--claims=', '--online'], ['/me/money', '/me/money/id', '/me/packages']],
    ['medicines', (p) => ['--scripts', `--repeats=${p}`], ['/me/scripts']],
    ['treatment', (p) => ['--specialists', `--treated=${p}`], ['/me/treatment']],
    ['the emergency card', (p) => ['--trips=', `--card=${p}`], ['/me/emergency']],
];
for (const [name, args, paths] of walks) test(`pages of ${name} can be read with large letters and by voice`, async ({ page }, info) => {
    test.skip(info.project.name !== 'small-phone', 'The smallest phone is the hardest one.');
    test.setTimeout(240_000);
    const [owner, phone] = [number(), number()];
    execFileSync('php', ['artisan', 'demo:centre', owner, `Walk ${owner.slice(5)}`, ...args(phone)]);
    await signIn(page, phone);
    await expect(page).not.toHaveURL(/sign-in/);
    await door(page, phone);
    for (const path of paths) {
        const [, from, key] = /^(.*)\/(id)$/.exec(path) ?? [];
        if (!from) { await reads(page, path); continue; }
        await page.goto(from);
        const row = await first(page, key!);
        expect(row, path).not.toBeNull();
        await reads(page, `${from}/${row!.link}/${row![key!]}`);
    }
});

test('a patient tells how it was, the centre answers and asks HQ, and the answer comes to the phone', async ({ page, browser }) => {
    test.setTimeout(180_000);
    const [owner, patient] = [number(), number()];
    const centre = `Sunrise ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--says=${patient}`]);
    const words = `Nobody told me where to go ${owner}`;
    await signIn(page, patient);
    await expect(page).not.toHaveURL(/sign-in/);
    await door(page, patient);
    await page.goto('/me');
    await expect(page.getByText('The centre has answered you')).toBeVisible();
    await page.getByRole('button', { name: 'Tell us how it was' }).click();
    await page.getByRole('button', { name: 'Send it' }).click();
    await expect(page.getByText('Choose what it was about.')).toBeVisible();
    await looksRight(page, 'says-empty');
    await page.getByRole('button', { name: 'How somebody talked with me' }).click();
    await page.getByRole('button', { name: 'It was very hard' }).click();
    await page.getByLabel('Tell us in your own words').fill(words);
    await looksRight(page, 'says-write');
    await page.getByRole('button', { name: 'Send it' }).click();
    await expect(done(page)).toContainText('Thank you for telling us');

    const lead = await someone(browser);
    await signIn(lead, owner);
    await lead.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(lead);
    await lead.getByRole('button', { name: new RegExp(centre) }).click();
    await lead.goto('/centre/family-says');
    const row = lead.getByRole('listitem').filter({ hasText: words });
    await expect(row).toContainText('Without a name');
    await looksRight(lead, 'says-board');
    await row.getByRole('button', { name: /^The program has to change/ }).click();
    await row.getByLabel('What does not work in the program?').fill('The page does not say which door to take.');
    await looksRight(lead, 'says-hq');
    await row.getByRole('button', { name: 'Ask HQ' }).click();
    await expect(done(lead)).toContainText('HQ has it');
    await row.getByRole('button', { name: /^Answer/ }).click();
    await row.getByLabel('Your answer').fill('You are right. A sign hangs at the door now.');
    await row.getByRole('button', { name: 'Send the answer' }).click();
    await expect(done(lead)).toContainText('Answered');
    await lead.getByRole('button', { name: 'Somebody tells me' }).click();
    await looksRight(lead, 'says-wrote');

    await page.reload();
    await expect(page.getByText('A sign hangs at the door now.')).toBeVisible();
    await looksRight(page, 'says-answer');
});
