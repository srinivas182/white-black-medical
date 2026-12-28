import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { expect, test, type Locator, type Page } from '@playwright/test';
import { menu, number, setUpSecondStep, signIn } from '../e2e/people';

const domain = '../../packages/domain';
const plan = JSON.parse(readFileSync(`${domain}/films.json`, 'utf8')) as { kilobytes: number; films: { key: string; steps: string[] }[] };
type Tap = { x: number; y: number } | null;
const taps: Record<string, Tap[]> = {};
const sizes: Record<string, number> = {};
const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first();

/** One picture, with the place where somebody taps next. The program makes it small itself, so nothing has to be installed. */
async function shot(page: Page, film: string, target: Locator | null) {
    if (target) { await target.scrollIntoViewIfNeeded(); await target.evaluate((el) => el.scrollIntoView({ block: 'center' })); }
    // No round help button on top of what is shown, and no message of the step before.
    await page.addStyleTag({ content: 'button.fixed[aria-haspopup=dialog]{display:none!important}*{caret-color:transparent!important}' });
    await page.waitForTimeout(350);
    const size = page.viewportSize()!;
    const box = target ? await target.boundingBox() : null;
    const png = (await page.screenshot()).toString('base64');
    const small = await page.context().newPage();
    const webp = await small.evaluate(async (data) => {
        const img = new Image();
        img.src = `data:image/png;base64,${data}`;
        await img.decode();
        const c = document.createElement('canvas');
        c.width = img.width; c.height = img.height;
        c.getContext('2d')!.drawImage(img, 0, 0);
        return c.toDataURL('image/webp', 0.62).split(',')[1]!;
    }, png);
    await small.close();
    const list = (taps[film] ??= []);
    list.push(box ? { x: Math.round((1000 * (box.x + Math.min(box.width / 2, 150))) / size.width) / 10, y: Math.round((1000 * (box.y + box.height / 2)) / size.height) / 10 } : null);
    const file = Buffer.from(webp, 'base64');
    mkdirSync(`public/films/${film}`, { recursive: true });
    writeFileSync(`public/films/${film}/${list.length}.webp`, file);
    sizes[film] = (sizes[film] ?? 0) + file.length;
}

test('records the short films', async ({ page }) => {
    test.setTimeout(400_000);
    if (existsSync('public/films')) rmSync('public/films', { recursive: true });
    const [owner, patient] = [number(), number()];
    const centre = 'Sunrise Medical Centre';
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--follow=${patient}`, '--inbox']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).first().click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).first().click();

    // Order tests with a few taps.
    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Zanele Dube' }).filter({ visible: true }).first().click();
    const card = page.getByRole('button', { name: /^Tests/ }).filter({ visible: true }).first();
    await shot(page, 'order', card);
    await card.click();
    const set = page.getByRole('button', { name: /^First visit/ });
    await shot(page, 'order', set);
    await set.click();
    await shot(page, 'order', page.getByRole('button', { name: 'Sugar', exact: true }));
    await shot(page, 'order', page.getByLabel(/^Why\?/));
    await shot(page, 'order', press(page, 'Order'));
    await press(page, 'Order').click();
    const again = press(page, 'It is needed again');
    const written = page.getByRole('status').filter({ hasText: 'is written down' });
    await expect(again.or(written)).toBeVisible();
    if (await again.isVisible()) await again.click();
    await expect(written).toBeVisible();
    await page.evaluate(() => window.scrollTo(0, 0));
    await shot(page, 'order', null);

    // Take a sample. The same patient has tubes to take now.
    await press(page, 'Take the samples').click();
    await expect(page.getByRole('heading', { name: 'Who is this?' })).toBeVisible();
    await shot(page, 'sample', null);
    await page.getByLabel(/^The patient said/).check();
    await page.getByLabel(/^Birth date/).fill('1991-04-17');
    await shot(page, 'sample', page.getByLabel(/^Birth date/));
    await page.getByRole('group', { name: 'How do you know who it is?' }).getByRole('button').first().click();
    await shot(page, 'sample', press(page, 'Check and make the labels'));
    await press(page, 'Check and make the labels').click();
    await shot(page, 'sample', press(page, 'Print the labels'));
    const tube = page.getByRole('listitem').filter({ has: page.getByRole('button', { name: 'It is taken' }) }).first();
    const code = /[2-9A-Z]{5}-[2-9A-Z]{5}/.exec(await tube.innerText())![0];
    await tube.getByRole('textbox').fill(code.slice(-4));
    await shot(page, 'sample', tube.getByRole('button', { name: 'It is taken' }));

    // Results, one after the other.
    await menu(page, 'My day');
    await shot(page, 'results', page.getByRole('button', { name: 'More', exact: true }));
    await page.goto('/centre/results');
    await shot(page, 'results', press(page, 'Begin'));
    await press(page, 'Begin').click();
    await expect(press(page, 'I have read it')).toBeVisible();
    await page.waitForTimeout(400);
    await page.getByTestId('row').first().evaluate((el) => el.scrollIntoView({ block: 'start' }));
    await shot(page, 'results', null);
    await shot(page, 'results', press(page, 'I have read it'));
    const first = await page.getByTestId('row').first().getAttribute('id');
    await press(page, 'I have read it').click();
    await expect(page.locator(`[id="${first}"]`)).toHaveCount(0);
    await expect(press(page, 'I have read it')).toBeVisible();
    await page.getByTestId('row').first().evaluate((el) => el.scrollIntoView({ block: 'start' }));
    await shot(page, 'results', null);

    // Away.
    await page.goto('/centre/results');
    await page.getByRole('button', { name: /^End:/ }).first().click();
    await expect(page.getByRole('button', { name: /^End:/ })).toHaveCount(0);
    await page.goto('/centre/results');
    await shot(page, 'away', press(page, 'I am away'));
    await press(page, 'I am away').click();
    await page.getByLabel('Who reads the results?').selectOption({ label: 'Dr Sizwe Ndlovu' });
    await shot(page, 'away', page.getByLabel('Who reads the results?'));
    const today = await page.getByLabel('First day').inputValue();
    await page.getByLabel('Last day').fill(new Date(Date.parse(`${today}T12:00:00Z`) + 4 * 86_400_000).toISOString().slice(0, 10));
    await shot(page, 'away', press(page, 'Write it down'));
    await press(page, 'Write it down').click();
    await expect(page.getByRole('button', { name: /^End:/ })).toBeVisible();
    await shot(page, 'away', page.getByRole('button', { name: /^End:/ }));

    // Register a patient.
    await page.goto('/centre/patients');
    await shot(page, 'register', press(page, 'Register a patient'));
    await press(page, 'Register a patient').click();
    await shot(page, 'register', press(page, 'No ID now'));
    await press(page, 'No ID now').click();
    await page.getByLabel('First name').fill('Amahle');
    await page.getByLabel('Last name').fill('Example');
    await page.getByLabel('Birth date').fill('1994-02-11');
    await page.getByRole('button', { name: 'Female', exact: true }).click();
    await shot(page, 'register', page.getByLabel('Birth date'));
    await page.getByRole('button', { name: /^The patient/ }).click();
    await shot(page, 'register', page.getByRole('button', { name: 'Register', exact: true }));
    await page.getByRole('button', { name: 'Register', exact: true }).click();
    await expect(page.getByRole('status').filter({ hasText: 'is registered' })).toBeVisible();
    await shot(page, 'register', null);

    for (const f of plan.films) {
        expect(taps[f.key], f.key).toHaveLength(f.steps.length);
        expect(sizes[f.key]! / 1024, f.key).toBeLessThan(plan.kilobytes);
    }
    const mark = createHash('sha256').update(plan.films.flatMap((f) => f.steps.map((_, i) => readFileSync(`public/films/${f.key}/${i + 1}.webp`).toString('base64'))).join('')).digest('hex').slice(0, 8);
    writeFileSync(`${domain}/film-shots.json`, `${JSON.stringify({ size: page.viewportSize(), mark, kilobytes: Object.fromEntries(Object.entries(sizes).map(([k, n]) => [k, Math.ceil(n / 1024)])), shots: taps }, null, 2)}\n`);
});
