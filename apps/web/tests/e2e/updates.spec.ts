import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
const php = (code: string) => artisan('tinker', '--execute', code);
/** Only this one: other tests may have other updates out at the same time. */
const forget = () => php(`foreach (['updates' => 'key', 'update_counts' => 'update_key', 'update_errors' => 'update_key', 'update_voices' => 'update_key'] as $t => $key) { DB::table($t)->where($key, 'day-list')->delete(); }`);
/** An update counts for the whole program, so this runs once and looks at all sizes itself. */
const sizes = { computer: { width: 1440, height: 900 }, phone: { width: 390, height: 844 }, small: { width: 340, height: 640 } };
async function everySize(page: Page, name: string) {
    for (const [size, box] of Object.entries(sizes)) {
        await page.setViewportSize(box);
        await looksRight(page, `${name}-${size}`);
    }
    await page.setViewportSize(sizes.computer);
}
const used = (on: number, errors: number, off: number) => php(`$u = App\\Updates\\Update::query()->where('key', 'day-list')->sole(); foreach ([[true, ${on}, ${errors}], [false, ${off}, 3]] as [$with, $pages, $bad]) { foreach ([0, 24, 48] as $h) { DB::table('update_counts')->upsert([['update_key' => $u->key, 'step' => $u->step, 'hour' => now()->subHours($h)->startOfHour(), 'with_it' => $with, 'pages' => intdiv($pages, 3), 'errors' => $h === 0 ? $bad : 0, 'slow' => 0]], ['update_key', 'step', 'hour', 'with_it']); } }`);

test('a new function goes to one centre, on in a wave, and back by itself when it makes errors', async ({ page, browser }) => {
    test.skip(test.info().project.name !== 'computer', 'One update for the whole program: it looks at all sizes itself.');
    test.setTimeout(300_000);
    forget();
    const [boss, owner] = [number(), number()];
    const centre = `New ${owner.slice(4)}`;
    artisan('hq:add', boss, 'Lindiwe Maseko', 'hq-super-admin');
    artisan('demo:centre', owner, centre);

    const clinic = await (await browser.newContext()).newPage();
    await signIn(clinic, owner);
    await clinic.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(clinic);
    await clinic.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(clinic, 'Settings');
    await clinic.getByRole('button', { name: /^Early/ }).click();
    await expect(done(clinic)).toContainText('You get new functions early');
    await menu(clinic, 'Diary');
    await expect(clinic.getByRole('button', { name: 'Waiting list' })).toBeVisible();
    await expect(clinic.getByRole('button', { name: 'This day on paper' })).toHaveCount(0);

    await signIn(page, boss);
    await page.getByRole('button', { name: /HQ/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /HQ/ }).click();
    await menu(page, 'Updates');
    await page.getByRole('button', { name: 'Check', exact: true }).click();
    await expect(page.getByText('No centre can read another one')).toBeVisible();
    await page.getByRole('button', { name: 'Open The day on paper', exact: true }).click();
    await page.getByLabel('Find a centre').fill(centre);
    await page.getByLabel(new RegExp(`^${centre}, wants to be first`)).check();
    await everySize(page, 'update-start');
    await page.getByRole('button', { name: 'Give it to 1 centre' }).click();
    await expect(done(page)).toContainText('The first centres have it');
    await expect(page.getByRole('heading', { name: '1 centre tries it' })).toBeVisible();

    await clinic.goto('/centre');
    await expect(clinic.getByRole('heading', { name: 'New: The day on paper' })).toBeVisible();
    await everySize(clinic, 'update-news');
    await clinic.getByRole('button', { name: 'Try it' }).click();
    await expect(clinic.getByRole('heading', { name: 'Visits today' })).toBeVisible();
    await everySize(clinic, 'day-list');
    await clinic.goto('/centre');
    await clinic.getByRole('button', { name: 'Something is wrong' }).click();
    await clinic.getByRole('button', { name: 'Tell HQ' }).click();
    await expect(clinic.getByText('Say in a few words what is wrong.')).toBeVisible();
    await clinic.getByLabel(/^What is wrong/).fill('We want the room bigger on the paper');
    await clinic.getByRole('button', { name: 'Tell HQ' }).click();
    await expect(done(clinic)).toContainText('Thank you, we look at it');

    // Two days later: enough use, no errors.
    php(`App\\Updates\\Update::query()->where('key', 'day-list')->sole()->update(['started_at' => now()->subDays(3), 'step_at' => now()->subDays(2)]);`);
    used(600, 1, 9000);
    await page.reload();
    await expect(page.getByText('We want the room bigger on the paper')).toBeVisible();
    await everySize(page, 'update-good');
    await page.getByRole('button', { name: 'Give it to 10%' }).click();
    await expect(done(page)).toContainText('10% of the centres have it');
    await expect(page.getByRole('button', { name: /^Give it to/ })).toHaveCount(0);

    // Now it makes errors, and nobody is looking.
    used(300, 21, 9000);
    php(`DB::table('update_errors')->insert(['update_key' => 'day-list', 'for_centre_id' => App\\Centres\\Centre::query()->where('name', '${centre}')->sole()->id, 'page' => 'centre.diary.paper', 'created_at' => now()]);`);
    artisan('updates:watch');
    await page.reload();
    await expect(page.getByRole('heading', { name: 'No centre has it now' })).toBeVisible();
    await expect(page.getByText(/took it back from every centre: Errors on 7%/).first()).toBeVisible();
    await everySize(page, 'update-back');
    await clinic.goto('/centre');
    await expect(clinic.getByRole('heading', { name: 'The day on paper is taken back' })).toBeVisible();
    await everySize(clinic, 'update-gone');
    expect((await clinic.goto('/centre/diary/paper'))?.status()).toBe(404);

    await page.getByRole('button', { name: 'All updates' }).click();
    await expect(page.getByRole('heading', { name: '1 update needs you' })).toBeVisible();
    await everySize(page, 'updates');
    forget();
});
