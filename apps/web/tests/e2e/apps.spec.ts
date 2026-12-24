import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { usable } from './checks';
import { appCode, number } from './people';

/** Inside the apps the page itself scrolls in a box, so a tall screen shows all of it. */
async function shot(page: Page, name: string) {
    await usable(page);
    const wide = await page.evaluate(() => [...document.querySelectorAll('*')].filter((e) => { const r = e.getBoundingClientRect(); return r.width > 0 && (r.right > window.innerWidth + 1 || r.left < -1); }).length);
    expect(wide).toBe(0);
    const small = await page.evaluate(() => [...document.querySelectorAll('[role=button],[role=tab],input')].map((e) => ({ r: e.getBoundingClientRect(), n: e.getAttribute('aria-label') ?? '' })).filter(({ r, n }) => r.width > 0 && r.height < 43.5 && !/steps$/.test(n)).map(({ r, n }) => `${n} ${Math.round(r.height)}`));
    expect(small).toEqual([]);
    if (!process.env.SHOTS) return;
    const size = page.viewportSize()!;
    const tall = await page.evaluate(() => { const box = [...document.querySelectorAll('*')].sort((a, b) => b.scrollHeight - b.clientHeight - (a.scrollHeight - a.clientHeight))[0]!; return window.innerHeight + box.scrollHeight - box.clientHeight; });
    await page.setViewportSize({ width: size.width, height: tall });
    await page.waitForTimeout(300);
    await page.screenshot({ path: `${process.env.SHOTS}/app-${name}.png` });
    await page.setViewportSize(size);
}
const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name }).click();

async function signIn(page: Page, phone: string) {
    await page.getByLabel('Phone number').fill(phone);
    await press(page, 'Send me a code');
    const code = await page.getByTestId('code').innerText();
    await page.getByLabel('Code', { exact: true }).fill(code);
    await press(page, 'Sign in');
}

test('patient app: sign in, family, privacy, sign out', async ({ page }) => {
    test.setTimeout(60_000);
    await page.goto('http://localhost:8091');
    await expect(page.getByText('Your care, in one place')).toBeVisible();
    await press(page, 'Send me a code');
    await expect(page.getByText('Type your phone number.', { exact: true })).toBeVisible();
    await shot(page, 'patient-sign-in');
    await signIn(page, number());
    await expect(page.getByText('Tell us who you are')).toBeVisible();
    const add = async (first: string, d: string, m: string, y: string) => {
        await page.getByLabel('First name').fill(first);
        await page.getByLabel('Last name').fill('Khumalo');
        await page.getByLabel('Day').fill(d);
        await page.getByLabel('Month').fill(m);
        await page.getByLabel('Year').fill(y);
        await press(page, 'Save this person');
    };
    await press(page, 'Start');
    await add('Lerato', '31', '2', '1992');
    await expect(page.getByText('Check the birth date.', { exact: false })).toBeVisible();
    await shot(page, 'patient-add');
    await add('Lerato', '14', '3', '1992');
    await expect(page.getByText('Lerato is added')).toBeVisible();
    await press(page, 'Add a person');
    await add('Amo', '2', '5', '2020');
    await expect(page.getByText('Amo Khumalo')).toBeVisible();
    await shot(page, 'patient-home');

    await press(page, 'Correct Amo Khumalo');
    await expect(page.getByLabel('Year')).toHaveValue('2020');
    await page.getByLabel('First name').fill('Amogelang');
    await press(page, 'Save this person');
    await expect(page.getByText('Amogelang is saved')).toBeVisible();
    await page.getByRole('tab', { name: 'Privacy' }).click();
    await press(page, 'Yes to Reminders by message');
    await expect(page.getByText('Saved for Lerato')).toBeVisible();
    await press(page, 'Answers for Amogelang');
    await press(page, 'No to News and offers');
    await expect(page.getByText('6 questions for you')).toBeVisible();
    await shot(page, 'patient-privacy');
    await page.getByRole('button', { name: 'Sign out', exact: true }).click();
    await expect(page.getByLabel('Phone number')).toBeVisible();
});

test('patient app: says so when there is no connection', async ({ page }) => {
    await page.goto('http://localhost:8091');
    await page.route('**/api/v1/**', (r) => r.abort());
    await page.getByLabel('Phone number').fill(number());
    await press(page, 'Send me a code');
    await expect(page.getByText('No connection')).toBeVisible();
    await expect(page.getByLabel('Phone number')).not.toHaveValue('');
    await shot(page, 'patient-offline');
});

test('care app: second step, my day and prices', async ({ page }) => {
    test.setTimeout(60_000);
    const phone = number();
    const centre = `Sunrise ${phone.slice(-4)}`;
    execFileSync('php', ['artisan', 'demo:centre', phone, centre]);
    await page.goto('http://localhost:8092');
    await signIn(page, phone);
    await shot(page, 'care-places');
    await press(page, new RegExp(centre));
    const secret = await page.getByTestId('secret').innerText();
    await shot(page, 'care-second-step');
    await page.getByLabel('Code from the app').fill(appCode(secret));
    await press(page, 'Turn on the second step');
    await expect(page.getByText('Keep these codes safe')).toBeVisible();
    await press(page, 'I have written them down');
    await expect(page.getByText('Good to see you, Naledi')).toBeVisible();
    await shot(page, 'care-day');
    await page.getByRole('tab', { name: 'Prices' }).click();
    await expect(page.getByText('R520')).toBeVisible();
    await page.getByLabel('Find a service').fill('video');
    await expect(page.getByText('R520')).toHaveCount(0);
    await page.getByLabel('Find a service').fill('');
    await shot(page, 'care-prices');
});

test('care app: register a patient, warning for a double', async ({ page }) => {
    test.setTimeout(60_000);
    const phone = number();
    const centre = `Sunrise ${phone.slice(-4)}`;
    execFileSync('php', ['artisan', 'demo:centre', phone, centre]);
    await page.goto('http://localhost:8092');
    await signIn(page, phone);
    await press(page, new RegExp(centre));
    await page.getByLabel('Code from the app').fill(appCode(await page.getByTestId('secret').innerText()));
    await press(page, 'Turn on the second step');
    await press(page, 'I have written them down');
    await page.getByRole('tab', { name: 'Patients' }).click();
    await expect(page.getByText('Kagiso Molefe')).toBeVisible();
    await shot(page, 'care-patients');
    await press(page, 'Register a patient');
    await press(page, 'Register');
    await expect(page.getByText('Type the first name.').first()).toBeVisible();
    await page.getByLabel('ID number').fill('7503305044089');
    await expect(page.getByText('The number is right.', { exact: false })).toBeVisible();
    await expect(page.getByLabel('Year')).toHaveValue('1975');
    await page.getByLabel('First name').fill('Sizwe');
    await page.getByLabel('Last name').fill('Mthembu');
    await press(page, 'The patient, Cash, card or bank transfer');
    await expect(page.getByText('Type the first name.')).toHaveCount(0);
    await shot(page, 'care-register');
    await press(page, 'Register');
    await expect(page.getByText('Sizwe Mthembu is registered')).toBeVisible();
    await shot(page, 'care-patient');

    await press(page, 'All patients');
    await press(page, 'Register a patient');
    await press(page, 'No ID now');
    await page.getByLabel('First name').fill('Siswe');
    await page.getByLabel('Last name').fill('Mthembu');
    await page.getByLabel('Day', { exact: true }).fill('30');
    await page.getByLabel('Month').fill('3');
    await page.getByLabel('Year').fill('1975');
    await press(page, /^Male$/);
    await press(page, 'The patient, Cash, card or bank transfer');
    await press(page, 'Register');
    await expect(page.getByText('Is this the same person?')).toBeVisible();
    await shot(page, 'care-double');
    await press(page, 'Yes, open this file');
    await expect(page.getByText('7503305044089')).toBeVisible();

    await press(page, 'Make a bill');
    await press(page, 'Make the bill');
    await expect(page.getByText('Choose at least one service.')).toBeVisible();
    await press(page, 'Add Doctor visit');
    await press(page, 'Add Injection');
    await page.getByLabel('Discount in rand or %').fill('10%');
    await page.getByLabel('Reason for the discount').fill('Pensioner');
    await expect(page.getByText('R603', { exact: true })).toBeVisible();
    await shot(page, 'care-new-bill');
    await press(page, 'Make the bill');
    await expect(page.getByText('R603 to pay')).toBeVisible();
    await press(page, 'Cash');
    await shot(page, 'care-bill');
    await press(page, 'Save the payment');
    await expect(page.getByText('Paid in full')).toBeVisible();
    await press(page, 'All bills');
    await expect(page.getByText('How it came in today')).toBeVisible();
    await shot(page, 'care-bills');
});

test('care app: a patient without a workplace gets a kind answer', async ({ page }) => {
    await page.goto('http://localhost:8092');
    await signIn(page, number());
    await expect(page.getByText('No workplace yet')).toBeVisible();
});
