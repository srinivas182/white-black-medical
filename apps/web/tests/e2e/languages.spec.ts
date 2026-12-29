import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { fits, usable } from './checks';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

test.beforeAll(() => { execFileSync('php', ['artisan', 'demo:languages', '--read=40']); });

const first = async (page: Page) => {
    await page.getByLabel('Igama', { exact: true }).fill('Lerato');
    await page.getByLabel('Isibongo').fill('Khumalo');
    await page.getByLabel('Usuku lokuzalwa').fill('1992-03-14');
    await page.getByRole('button', { name: 'Londoloza lo muntu' }).click();
};

test('a patient reads the pages in isiZulu from the first screen on, and goes back to English', async ({ page }) => {
    await page.goto('/sign-in');
    await page.getByRole('button', { name: 'isiZulu' }).click();
    await expect(page.getByRole('heading', { name: 'Ngena' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'isiZulu' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByText('Nobody has checked them yet', { exact: false })).toBeVisible();
    await looksRight(page, 'language-sign-in');
    await page.getByLabel('Inombolo yocingo').fill(number());
    await page.getByRole('button', { name: 'Ngithumelele ikhodi' }).click();
    const code = await page.getByTestId('code').innerText();
    await page.getByLabel('Ikhodi', { exact: true }).fill('12');
    await page.getByRole('button', { name: 'Ngena' }).click();
    // What the server says is in the same language.
    await expect(page.getByRole('alert').filter({ hasText: 'Bhala izinombolo ezingu-6' })).toBeVisible();
    await page.getByLabel('Ikhodi', { exact: true }).fill(code);
    await page.getByRole('button', { name: 'Ngena' }).click();
    await page.waitForURL((u) => !u.pathname.includes('sign-in'));
    await page.goto('/me');
    await first(page);
    await expect(page.getByRole('heading', { name: 'Sawubona, Lerato' })).toBeVisible();
    await looksRight(page, 'language-home');
    // Most of it is still English, so the page does not say that it is isiZulu.
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await page.getByRole('button', { name: 'English' }).click();
    await expect(page.getByRole('heading', { name: 'Hello, Lerato' })).toBeVisible();
    await page.reload();
    await expect(page.getByRole('heading', { name: 'Hello, Lerato' })).toBeVisible();
});

test('every page of a patient works with a screen reader, the keyboard, large text and no movement', async ({ page }) => {
    test.setTimeout(240_000);
    const [owner, phone] = [number(), number()];
    execFileSync('php', ['artisan', 'demo:centre', owner, `Family ${owner.slice(4)}`, `--family=${phone}`]);
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await signIn(page, phone);
    await page.waitForURL((u) => !u.pathname.includes('sign-in'));
    const paths = ['/me', '/me/visits', '/me/book', '/me/passport', '/me/scripts', '/me/share', '/me/privacy', '/me/packages', '/me/treatment', '/me/stay', '/me/stay/medicines', '/me/care', '/me/home', '/me/help', '/me/leave'];
    for (const large of [false, true]) {
        for (const path of paths) {
            const answer = await page.goto(path);
            expect(answer?.status(), path).toBe(200);
            await page.evaluate((on) => { localStorage.setItem('bwm-large-text', on ? '1' : ''); document.documentElement.dataset.text = on ? 'large' : 'normal'; }, large);
            // One heading of the page, and each part has a name that a voice can read.
            await expect(page.getByRole('heading', { level: 1 })).toHaveCount(1);
            const nameless = await page.evaluate(() => [...document.querySelectorAll('button,a[href],input:not([type=hidden]),select,textarea')].filter((e) => (e as HTMLElement).offsetParent && !(e.getAttribute('aria-label') || e.textContent?.trim() || (e as HTMLInputElement).labels?.length || e.getAttribute('aria-labelledby'))).map((e) => e.outerHTML.slice(0, 90)));
            expect(nameless, path).toEqual([]);
            await fits(page);
            await usable(page);
            const moving = await page.evaluate(() => document.getAnimations().filter((a) => a.playState === 'running').length);
            expect(moving, path).toBe(0);
        }
    }
});

test('the keyboard reaches everything, and the first stop is the way past the menu', async ({ page }) => {
    await signIn(page, number());
    await page.waitForURL((u) => !u.pathname.includes('sign-in'));
    await page.goto('/me/help');
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await page.keyboard.press('Tab');
    const skip = page.getByRole('link', { name: 'Skip the menu' });
    await expect(skip).toBeFocused();
    await expect(skip).toBeInViewport();
    await page.keyboard.press('Enter');
    await expect(page.locator('main')).toBeFocused();
    // Every stop shows where it is.
    for (let i = 0; i < 12; i++) {
        await page.keyboard.press('Tab');
        const seen = await page.evaluate(() => { const e = document.activeElement as HTMLElement; if (e === document.body) return 'end'; const s = getComputedStyle(e); return s.outlineStyle !== 'none' && parseFloat(s.outlineWidth) >= 2 ? 'ring' : e.outerHTML.slice(0, 120); });
        expect(['ring', 'end']).toContain(seen);
        if (seen === 'end') break;
    }
});

test('HQ reads the texts, writes one, and a native speaker checks it', async ({ page, browser }) => {
    const phone = number();
    execFileSync('php', ['artisan', 'hq:add', phone, 'Lindiwe Maseko', 'hq-super-admin']);
    await signIn(page, phone);
    await page.getByRole('button', { name: /HQ/ }).first().click();
    await setUpSecondStep(page);
    await page.goto('/hq/words/zu');
    await expect(page.getByRole('heading', { name: 'isiZulu: a first try, only for tests' })).toBeVisible();
    await looksRight(page, 'words');
    // Each size of screen has its own text, so runs next to each other do not meet.
    const english = ({ phone: 'Number of today', computer: 'Name of the medical aid', laptop: 'The desk can read this', 'small-phone': 'Visits per person' } as Record<string, string>)[test.info().project.name]!;
    const words = `Ukubhukha ${phone.slice(5)}`;
    await page.getByLabel('Find a text').fill(english);
    await page.getByLabel('Find a text').press('Enter');
    const row = page.getByTestId('word').filter({ has: page.getByText(english, { exact: true }) });
    await expect(page).toHaveURL(/find=/);
    await expect(row).toHaveCount(1);
    await row.getByRole('button', { name: /^(Write|Change): / }).click();
    await row.getByLabel('Text').fill(`${words} {0}`);
    await expect(row.getByText('Keep each blank', { exact: false })).toBeVisible();
    await row.getByLabel('Text').fill(words);
    await row.getByRole('button', { name: 'Save as a draft' }).click();
    await expect(done(page)).toContainText('Saved as a draft');
    await expect(row).toContainText(words);
    await row.getByRole('button', { name: /^Read by a native speaker/ }).click();
    await row.getByRole('button', { name: 'It is right' }).click();
    await expect(row.getByText('Tick the box', { exact: false })).toBeVisible();
    await looksRight(page, 'words-check');
    await row.getByLabel(/^Who read it/).fill('Nomsa Dlamini');
    await row.getByLabel(/^This person speaks/).check();
    await row.getByRole('button', { name: 'It is right' }).click();
    await expect(done(page)).toContainText('Checked');
    await expect(row).toContainText('Read by Nomsa Dlamini');
    await row.getByRole('button', { name: /^Take back/ }).click();
    await expect(done(page)).toContainText('Taken back');
    const other = await someone(browser);
    const answer = await other.request.get('/words/zu');
    expect(answer.ok()).toBe(true);
    await other.close();
});
