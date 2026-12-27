import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

// The browser plays a microphone.
test.use({ launchOptions: { executablePath: process.env.CHROMIUM_PATH || undefined, args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'] } });
const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await expect(page.getByRole('navigation').first()).toBeVisible();
}

test('a doctor shows a result in plain words with an own voice, the patient listens and asks, and gets an answer', async ({ page: doctor, browser }) => {
    test.setTimeout(240_000);
    const [owner, patient] = [number(), number()];
    const centre = `Letters ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--letters=${patient}`]);
    await enter(doctor, owner, centre);
    await menu(doctor, 'Tests');
    await press(doctor, 'Results and patients');
    await expect(doctor.getByRole('heading', { name: '1 patient waits for an answer' })).toBeVisible();
    await looksRight(doctor, 'letters-board');
    await press(doctor, 'Answer Karabo Mahlangu');
    await doctor.getByLabel(/^Your answer/).fill('Yes. One piece of fruit in the morning is fine.');
    await press(doctor, 'Send my answer');
    await expect(done(doctor)).toContainText('Your answer is sent');
    await press(doctor, 'I called Imraan Osman');
    await doctor.getByLabel('What was said?').fill('He comes tomorrow at 10');
    await press(doctor, 'Write it down');
    await expect(done(doctor)).toContainText('Written down');
    await expect(doctor.getByRole('heading', { name: '1 result is not told yet' })).toBeVisible();
    await press(doctor, 'Lindiwe Mthembu knows about Sugar');
    await doctor.getByLabel('How did the patient hear it?').fill('In the room, last week');
    await press(doctor, 'Write it down');
    await expect(doctor.getByRole('heading', { name: 'Every patient knows' })).toBeVisible();

    // The new result. Creatinine is above the range, so "as it should be" is not offered.
    await press(doctor, 'Tests');
    await press(doctor, 'Read Kidney and salts of Zanele Dube');
    await expect(doctor).toHaveURL(/listen=1/);
    await expect(doctor.getByRole('button', { name: /^As it should be/ })).toHaveCount(0);
    await press(doctor, 'Show it to the patient');
    await expect(doctor.getByText('Choose how it looks.')).toBeVisible();
    await doctor.getByRole('button', { name: /^A little different, and that is fine/ }).click();
    await press(doctor, 'Drink water');
    await doctor.getByLabel(/^What does it mean/).fill('Your kidneys work a little slower than usual. Drink enough water, about 8 glasses a day. We test it once more to be sure.');
    await press(doctor, 'Say it in my own voice');
    await expect(doctor.getByRole('timer')).toHaveText('0:02', { timeout: 15_000 });
    await press(doctor, 'Stop');
    await expect(doctor.getByRole('button', { name: /^Hear Dr Naledi Mokoena/ })).toBeVisible();
    await press(doctor, 'Test again');
    const day = new Date(Date.now() + 90 * 86_400_000).toISOString().slice(0, 10);
    await doctor.getByLabel('About which day?').fill(day);
    await doctor.getByText('What the patient will see').click();
    await looksRight(doctor, 'letters-show');
    await press(doctor, 'Show it to the patient');
    await expect(done(doctor)).toContainText('The patient can see it');
    await expect(doctor.getByText('Not opened yet.')).toBeVisible();

    // The patient.
    const home = await someone(browser);
    await signIn(home, patient);
    await home.getByLabel('Birth date').fill('1991-04-17');
    await home.getByRole('button', { name: 'Open' }).click();
    await expect(home.getByText('Your doctor has 2 new things for you')).toBeVisible();
    await home.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(home.getByRole('heading', { name: '2 results are new' })).toBeVisible();
    await looksRight(home, 'letters-mine');
    await home.getByRole('button', { name: /^Kidney and salts/ }).click();
    await expect(home.getByRole('heading', { name: 'A little different, and that is fine' })).toBeVisible();
    await expect(home.getByText('Above the usual range')).toBeVisible();
    const sound = home.waitForResponse((r) => r.url().endsWith('/voice'));
    await home.getByRole('button', { name: /^Hear Dr Naledi Mokoena/ }).click();
    expect((await sound).status()).toBeLessThan(300);
    await expect(home.getByRole('button', { name: 'Pause' }).or(home.getByRole('button', { name: /^Hear/ }))).toBeVisible();
    await expect(home.getByText('This device cannot play it.', { exact: false })).toHaveCount(0);
    await home.getByRole('button', { name: 'I have a question' }).click();
    await home.getByRole('button', { name: 'Send my question' }).click();
    await expect(home.getByText('Write your question, at most 500 letters.')).toBeVisible();
    await home.getByLabel('Your question').fill('May I drink tea instead of water?');
    await looksRight(home, 'letters-ask');
    await home.getByRole('button', { name: 'Send my question' }).click();
    await expect(done(home)).toContainText('Your question is sent');

    // The answer, and the patient says that it is clear.
    await doctor.reload();
    await expect(doctor.getByText('May I drink tea instead of water?')).toBeVisible();
    await doctor.getByLabel(/^Your answer/).fill('Yes, without sugar.');
    await press(doctor, 'Send my answer');
    await expect(done(doctor)).toContainText('Your answer is sent');
    await home.reload();
    await expect(home.getByText('Yes, without sugar.')).toBeVisible();
    await home.getByRole('button', { name: 'Yes, it is clear' }).click();
    await expect(done(home)).toContainText('Good');
    await looksRight(home, 'letters-one');
    await doctor.reload();
    await expect(doctor.getByText(/^The patient said on .* that it is clear\.$/)).toBeVisible();
    await looksRight(doctor, 'letters-seen');

    // Sugar over one year.
    await home.getByRole('button', { name: 'My results' }).click();
    await home.getByRole('button', { name: /^Sugar As it should be/ }).click();
    await expect(home.getByText('Sugar over time').first()).toBeVisible();
    await looksRight(home, 'letters-trend');
});

test('the words about a test wait for a doctor', async ({ page }) => {
    test.setTimeout(120_000);
    const [owner, patient] = [number(), number()];
    const centre = `Words ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--letters=${patient}`]);
    await enter(page, owner, centre);
    await page.goto('/centre/tests/letters/words');
    await expect(page.getByRole('heading', { name: '2 of 4 tests have words' })).toBeVisible();
    await press(page, 'Write the words about Blood count');
    await press(page, 'Save');
    await expect(page.getByText('Write in simple words what this test looks at, at most 400 letters.')).toBeVisible();
    await page.getByLabel(/^What does this test look at/).fill('It counts the cells in your blood.');
    await looksRight(page, 'letters-words');
    await press(page, 'Save');
    await expect(done(page)).toContainText('Patients see it from now on.');
    await expect(page.getByRole('heading', { name: '3 of 4 tests have words' })).toBeVisible();
});
