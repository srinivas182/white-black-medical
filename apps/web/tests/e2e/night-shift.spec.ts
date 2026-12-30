import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

/** Our own walk through a night, because no nurse has done it yet: a dark page, one thumb, few taps, and no check less. */
async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}
/** Counts each tap on a button. Typing is the same in both ways, so it is not counted. */
async function count(page: Page) {
    await page.addInitScript(() => { document.addEventListener('click', (e) => { if (e.isTrusted && (e.target as Element).closest('button, a, summary')) sessionStorage.setItem('taps', String(Number(sessionStorage.getItem('taps') ?? 0) + 1)); }, true); });
}
const taps = (page: Page) => page.evaluate(() => { const n = Number(sessionStorage.getItem('taps') ?? 0); sessionStorage.setItem('taps', '0'); return n; });
async function dark(page: Page, name: string) {
    await expect(page.locator('html')).toHaveAttribute('data-look', 'night');
    const axe = await new AxeBuilder({ page }).withRules(['color-contrast']).analyze();
    expect(axe.violations.flatMap((v) => v.nodes.map((n) => `${n.target}: ${n.any[0]?.message}`)), name).toEqual([]);
    // Nothing big and bright: the light of one white card wakes a room.
    const bright = await page.evaluate(() => [...document.querySelectorAll<HTMLElement>('body, body *')].filter((el) => { const r = el.getBoundingClientRect(); const c = /rgba?\(([\d.]+), ([\d.]+), ([\d.]+)(?:, ([\d.]+))?/.exec(getComputedStyle(el).backgroundColor); return c !== null && c[4] !== '0' && r.width * r.height > 12_000 && Number(c[1]) * 0.2126 + Number(c[2]) * 0.7152 + Number(c[3]) * 0.0722 > 150; }).map((el) => `${el.tagName}.${el.className}`.slice(0, 120)));
    expect(bright, name).toEqual([]);
    await looksRight(page, name);
    // After a picture of the whole page the screen gets small again: wait until it rests, or a tap misses its button.
    let last = -1;
    await expect(async () => { const y = await page.evaluate(() => document.documentElement.scrollHeight + window.scrollY); const same = y === last; last = y; expect(same).toBe(true); }).toPass({ intervals: [150, 150, 150], timeout: 5000 });
}
const values = async (page: Page) => {
    for (const [label, value] of [[/^Blood pressure, upper/, '122'], [/^Blood pressure, lower/, '76'], [/^Pulse/, '78'], [/^Breaths/, '16'], [/^Temperature/, '36,8'], [/^Oxygen/, '97']] as const) await page.getByLabel(label).first().fill(value);
    await page.getByRole('button', { name: 'Awake', exact: true }).click();
    const no = page.getByRole('button', { name: 'No', exact: true });
    if (await no.count()) await no.click();
    await page.getByRole('button', { name: 'Save and sign' }).click();
    const sure = page.getByRole('button', { name: 'Yes, it is right. Save' });
    await expect(done(page).filter({ hasText: 'Saved' }).or(sure).first()).toBeVisible();
    if (await sure.count()) await sure.click();
    await expect(done(page)).toContainText('Saved');
};

test('a night on the ward: dark page, from bed to bed, and everybody handed over at once', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, doctor, nurse, pharmacist, second] = [number(), number(), number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--scripts', '--beds=', '--coming=', `--round=${doctor}`, `--nurse=${nurse}`, `--medicines=${pharmacist}`, '--shelf', `--cupboards=${second}`, '--scans', '--giving']);
    // Everybody is measured about now.
    execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); app(App\\Tenancy\\CentreContext::class)->run($c->id, function () use ($c) { $me = App\\Centres\\StaffMember::query()->orderBy('created_at')->first(); App\\Wards\\WardTask::query()->where('kind', 'measure')->whereNull('done_at')->get()->each(fn ($t) => $t->update(['off_at' => now(), 'off_by' => $me->id, 'end_words' => 'Test'])); foreach (App\\Wards\\Stay::query()->where('state', 'in')->get() as $i => $s) app(App\\Wards\\ShiftDesk::class)->plan($s->id, ['kind' => 'measure', 'words' => 'Measure', 'at' => now()->addMinutes(5 + $i), 'every' => 240, 'key' => (string) str()->uuid()], $me); });`]);
    await count(page);
    await come(page, nurse, centre);
    await page.goto('/centre/beds/shift');
    await page.getByRole('button', { name: 'Everybody', exact: false }).click();
    await page.getByRole('button', { name: 'Dark page' }).click();
    await dark(page, 'night-shift');

    // Before: back to the list after each person. Now: straight to the next bed.
    await page.getByRole('button', { name: /^Measure / }).first().click();
    await expect(page.getByText(/^Born .*Is it this person\? Ask for the name\.$/)).toBeVisible();
    await page.getByLabel(/^Blood pressure, upper/).press('Enter');
    await expect(page.getByLabel(/^Blood pressure, lower/)).toBeFocused();
    await dark(page, 'night-measure');
    await values(page);
    // What is late at this bed comes before the next bed.
    await expect(page.getByRole('heading', { name: 'Late at this bed' })).toBeInViewport();
    await page.getByRole('button', { name: /^Done: Turn to the other side/ }).click();
    await expect(page.getByRole('heading', { name: 'Late at this bed' })).toHaveCount(0);
    const next = page.getByRole('region', { name: 'Measure next' });
    await expect(next).toBeInViewport();
    await dark(page, 'night-next');
    await taps(page);
    const to = (await next.getByRole('button').innerText()).replace('Go to ', '');
    await next.getByRole('button').click();
    await expect(page.getByRole('heading', { name: `Measure ${to}` })).toBeVisible();
    await values(page);
    const now = await taps(page);
    await page.getByRole('button', { name: 'Tasks by the hour' }).click();
    if (await page.getByRole('button', { name: /^Measure / }).count() === 0) await page.getByRole('button', { name: /^Everybody/ }).click();
    await page.getByRole('button', { name: /^Measure / }).first().click();
    await values(page);
    const before = await taps(page);
    console.log(`[taps] one person measured: ${before} before, ${now} now`);
    expect(now).toBeLessThan(before);

    // Sleeping is said with one tap. The reason and the new hour stay as they were.
    await page.goto('/centre/beds/shift');
    await page.getByRole('button', { name: /^Everybody/ }).click();
    await page.getByRole('button', { name: /^Not now: / }).first().click();
    await page.getByRole('button', { name: 'Sleeps', exact: true }).click();
    await page.getByRole('button', { name: 'Move it' }).click();
    await expect(done(page)).toContainText('Moved');

    // Medicines: the way leads on, and the band comes first again at the next bed.
    await page.goto('/centre/beds/medicine-round');
    await dark(page, 'night-medicines');
    await page.getByRole('button', { name: /^Everybody/ }).click();
    await page.getByRole('button', { name: /^Go to this patient: / }).first().click();
    await dark(page, 'night-give');
    const medicine = page.getByRole('region', { name: 'Medicines next' });
    await expect(medicine).toBeVisible();
    await medicine.getByRole('button').click();
    await expect(page.getByRole('heading', { name: 'First the band' })).toBeVisible();
    await expect(page.getByText('Band scanned')).toHaveCount(0);

    // The end of the shift.
    await page.goto('/centre/beds/shift');
    await page.getByRole('button', { name: 'Hand over my people' }).click();
    await page.getByRole('button', { name: /^Offer / }).click();
    await expect(page.getByText('Choose a colleague.')).toBeVisible();
    await expect(page.getByText(/^Write what your colleague has to know/).first()).toBeVisible();
    const boxes = page.getByRole('textbox', { name: /^What does your colleague have to know\?/ });
    for (let i = 0; i < await boxes.count(); i++) await boxes.nth(i).fill(`Slept well, look again at ${i + 5}:00`);
    const people = await boxes.count();
    const other = await someone(browser);
    await come(other, second, centre);
    await other.goto('/centre/beds/shift');
    const name = await other.evaluate(() => (JSON.parse(document.querySelector('script[data-page]')?.textContent ?? '{}') as { props: { me: { name: string } } }).props.me.name);
    await page.getByRole('button', { name, exact: true }).click();
    await dark(page, 'night-hand-over');
    await page.getByRole('button', { name: /^Offer / }).click();
    await expect(done(page)).toContainText('Offered to your colleague');
    await other.reload();
    await expect(other.getByRole('button', { name: /^I take over: / })).toHaveCount(people);
    await expect(other.locator('html')).not.toHaveAttribute('data-look', 'night');
    await looksRight(other, 'night-offered');
    await other.getByRole('button', { name: /^I take over: / }).first().click();
    await expect(done(other)).toContainText('You look after this person now');

    // The doctor at night, and the next one after the note.
    const ward = await someone(browser);
    await come(ward, doctor, centre);
    await ward.goto('/centre/beds/round');
    await ward.getByRole('button', { name: 'Dark page' }).click();
    await dark(ward, 'night-round');
    await ward.getByRole('button', { name: /^(Begin|Go on with) the round$/ }).click();
    await dark(ward, 'night-round-stay');
    await ward.getByRole('button', { name: 'Speak or write the note' }).click();
    await ward.getByLabel(/^What I found/).fill('Sleeps, breathes quietly');
    await ward.locator('button[form="the-note"]').click();
    await expect(done(ward)).toContainText('Signed');
    await dark(ward, 'night-note-next');
    await ward.getByRole('region', { name: 'Next on the round' }).getByRole('button').click();
    await expect(ward.getByText('Not seen today', { exact: true })).toBeVisible();

    // Paper and other pages stay white, and the choice can be taken back.
    await page.goto('/centre/beds/shift');
    await page.emulateMedia({ media: 'print' });
    expect(await page.evaluate(() => getComputedStyle(document.body).backgroundColor)).toBe('rgb(255, 255, 255)');
    await page.emulateMedia({ media: 'screen' });
    await page.getByRole('button', { name: 'Dark page' }).click();
    await expect(page.locator('html')).not.toHaveAttribute('data-look', 'night');
});

test('every page of the beds can be read in the dark', async ({ page }, info) => {
    test.skip(!['phone', 'computer'].includes(info.project.name), 'The colours are the same on each size.');
    test.setTimeout(300_000);
    const owner = number();
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--scripts', '--beds=', '--coming=', '--round=', '--nurse=', '--day=', '--medicines=', '--shelf', '--cupboards=', '--scans', '--giving', '--lead=', '--close', '--cases=', '--cleans=', '--paper', '--news=']);
    await come(page, owner, centre);
    await page.goto('/centre/beds/shift');
    await page.getByRole('button', { name: 'Dark page' }).click();
    const stay = await page.evaluate(() => (JSON.parse(document.querySelector('script[data-page]')?.textContent ?? '{}') as { props: { shift: { people: { id: string }[] } } }).props.shift.people[0]!.id);
    const wrong: string[] = [];
    const seen: string[] = [];
    for (const path of [...['', '/lead', '/hours', '/last', '/day', '/medicine-round', '/medicine-round/rule', '/medicines', '/cupboards', '/scan', '/scan/setup', '/kitchen', '/round', '/sets', '/scores', '/cases', '/clean', '/coming', '/admissions', '/prices', '/ask', '/plan', '/family', '/paper', '/access', '/setup'].map((p) => `/centre/beds${p}`), ...['', '/chart', '/round', '/give', '/medicines', '/items', '/day', '/hours', '/last', '/risks', '/family'].map((p) => `/centre/stays/${stay}${p}`)]) {
        const answer = await page.goto(path);
        if (answer?.status() !== 200) continue;
        await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
        if (await page.locator('html[data-look="night"]').count() === 0) continue;
        seen.push(path.replace(stay, 'x'));
        const axe = await new AxeBuilder({ page }).withRules(['color-contrast']).analyze();
        wrong.push(...axe.violations.flatMap((v) => v.nodes.map((n) => `${path}: ${n.html.slice(0, 160)} ${n.any[0]?.message}`)));
    }
    console.log(`[dark] ${seen.length} pages: ${seen.join(' ')}`);
    expect(wrong).toEqual([]);
    expect(seen.length).toBeGreaterThan(30);
});
