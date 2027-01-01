import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
const hq = async (page: Page, role: string, name: string) => {
    const phone = number();
    artisan('hq:add', phone, name, role);
    await signIn(page, phone);
    await page.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(page);
};

test('a visitor reads the page, counts a price and begins to join', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await looksRight(page, 'site');
    await page.getByRole('radio', { name: 'Solo GP' }).click();
    const one = await page.getByTestId('total').innerText();
    await page.getByRole('button', { name: 'More', exact: true }).click();
    await expect(page.getByTestId('total')).not.toHaveText(one);
    await page.getByText('Do my patients pay for it?').click();
    await expect(page.getByText('No. Patients use it free.')).toBeVisible();
    await page.getByRole('link', { name: 'Begin with this' }).click();
    await expect(page.getByRole('button', { name: 'Solo GP' })).toHaveAttribute('aria-pressed', 'true');
});

test('a visitor finds the page for a hospital, and every page fits', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    const fold = page.getByText('Who it is for', { exact: true }).first();
    if (await fold.isVisible()) await fold.click(); else await page.getByRole('button', { name: 'All pages' }).click();
    await page.getByRole('navigation', { name: 'Main' }).getByRole('link', { name: 'For hospitals' }).filter({ visible: true }).first().click();
    await expect(page).toHaveURL(/\/for\/hospitals$/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('From the ambulance to the way home');
    await expect(page.getByRole('heading', { name: 'What gets easier in a hospital' })).toBeVisible();
    for (const path of ['for/hospitals', 'for/doctors', 'for/centres', 'for/laboratories', 'for/shops', 'for/patients', 'prices', 'switch', 'safety', 'news']) {
        await page.goto(`/${path}`);
        await looksRight(page, `site-${path.replace('/', '-')}`);
    }
});

test('HQ begins with a draft, a second person agrees, and a visitor reads and shares it', async ({ page, browser }) => {
    test.skip(!['computer', 'phone'].includes(test.info().project.name), 'The same page on a laptop');
    test.setTimeout(150_000);
    await hq(page, 'hq-sales', 'Karen Botha');
    await page.goto('/hq/news');
    await expect(page.getByText('The next two weeks')).toBeVisible();
    await looksRight(page, 'news-desk');
    await page.getByRole('button', { name: 'Write a new piece' }).click();
    const title = `A calm Monday ${number()}`;
    await page.getByLabel('Headline').fill(title);
    await page.getByLabel('Short text for the list').fill('Three things to do on Friday.');
    await page.getByLabel('The piece').fill('Most trouble of a Monday begins on a Friday afternoon, and it can be avoided.\n\n## On Friday\n- Call who comes first\n- Fill the printer');
    await page.getByLabel('Online from').fill(new Date(Date.now() + 2 * 3_600_000).toISOString().slice(0, 10));
    await looksRight(page, 'news-write');
    await page.getByRole('button', { name: 'Save the draft' }).click();
    await expect(done(page)).toContainText('Saved');
    await page.getByRole('button', { name: 'Ask for a second look' }).click();
    await expect(done(page)).toContainText('A second person can look now');
    const second = await someone(browser);
    await hq(second, 'hq-country-manager', 'Andile Zungu');
    await second.goto('/hq/news');
    await second.getByRole('button', { name: `Open ${title}` }).click();
    await second.getByRole('button', { name: 'Yes, I agree' }).click();
    await expect(done(second)).toContainText('Agreed');
    await page.goto('/news');
    await page.getByRole('link', { name: new RegExp(title) }).click();
    await expect(page.getByRole('heading', { level: 1, name: title })).toBeVisible();
    await expect(page.getByRole('listitem').filter({ hasText: 'Fill the printer' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'WhatsApp' })).toHaveAttribute('href', /wa\.me.*a-calm-monday/);
    await looksRight(page, 'news-piece');
    await second.getByRole('button', { name: 'Take it off the website' }).click();
    await expect(done(second)).toContainText('You can change it again');
    expect((await page.reload())?.status()).toBe(404);
});

test('one person of HQ writes, another one puts it online', async ({ page, browser }) => {
    test.skip(!['computer', 'phone'].includes(test.info().project.name), 'The editor is the same page on a laptop');
    test.setTimeout(120_000);
    await hq(page, 'hq-sales', 'Karen Botha');
    await page.goto('/hq/website');
    await expect(page.getByRole('region', { name: 'How the page looks' }).getByRole('heading', { level: 1, includeHidden: true })).toBeVisible();
    await looksRight(page, 'site-editor');
    // There is one website for the whole program, so only one size changes it.
    if (test.info().project.name !== 'computer') return;
    const words = `Small line ${number()}`;
    await page.getByLabel('Small line').fill(words);
    await page.getByRole('button', { name: 'Save the draft' }).click();
    await expect(done(page)).toContainText('Saved');
    await page.getByRole('button', { name: 'Ask for a second look' }).click();
    await expect(done(page)).toContainText('A second person can look now');

    const second = await someone(browser);
    await hq(second, 'hq-country-manager', 'Andile Zungu');
    await second.goto('/hq/website');
    await expect(second.getByRole('heading', { name: 'Karen Botha asks for your yes' })).toBeVisible();
    await looksRight(second, 'site-second');
    await second.getByRole('button', { name: 'Put it online' }).click();
    await expect(done(second)).toContainText('It is on the website');
    await page.goto('/');
    await expect(page.getByText(words)).toBeVisible();
    artisan('tinker', '--execute', "DB::table('website_versions')->delete();");
});

test('somebody adds an email and signs in with it', async ({ page }) => {
    await signIn(page, number());
    await expect(page).toHaveURL(/\/me$/);
    await page.goto('/email');
    const mail = `Nomsa.${number()}@Example.com`;
    await page.getByLabel('Email').fill(mail);
    await page.getByRole('button', { name: 'Send me a code' }).click();
    await page.getByLabel('Code', { exact: true }).fill(await page.getByTestId('code').innerText());
    await page.getByRole('button', { name: 'Save this email' }).click();
    await expect(done(page)).toContainText('Your email is saved');
    await looksRight(page, 'email');
    await page.context().clearCookies();
    await page.goto('/sign-in');
    await page.getByLabel('Phone number or email').fill(mail.toLowerCase());
    await page.getByRole('button', { name: 'Use a code' }).click();
    await page.getByLabel('Code', { exact: true }).fill(await page.getByTestId('code').innerText());
    await page.getByRole('button', { name: 'Sign in' }).click();
    await expect(page).toHaveURL(/\/me$/);
});
