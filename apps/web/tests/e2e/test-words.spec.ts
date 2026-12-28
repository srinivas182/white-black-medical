import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

/** One set of texts for everybody, so each size of screen has its own one. */
const mine = () => ({ phone: 'Malaria test', computer: 'Rheumatoid factor', laptop: 'Vitamin D', 'small-phone': 'Syphilis test' } as Record<string, string>)[test.info().project.name]!;

test('HQ asks a doctor, who signs, changes and says no on one page', async ({ page, browser }) => {
    test.setTimeout(180_000);
    const [owner, patient, phone] = [number(), number(), number()];
    execFileSync('php', ['artisan', 'demo:centre', owner, `Read ${owner.slice(4)}`, `--letters=${patient}`, '--ready-words']);
    execFileSync('php', ['artisan', 'hq:add', phone, 'Lindiwe Maseko', 'hq-super-admin']);
    await signIn(page, phone);
    await page.getByRole('button', { name: /HQ/ }).first().click();
    await setUpSecondStep(page);
    await page.goto('/hq/test-words');
    await expect(page.getByRole('heading', { name: 'Texts', exact: true })).toBeVisible();
    await looksRight(page, 'tw-hq');
    // A change of HQ ends the signature, or there was none.
    await page.getByLabel('Find a test').fill(mine());
    const row = page.getByTestId('text').filter({ has: page.getByRole('heading', { name: mine(), exact: true }) });
    await row.getByRole('button', { name: `Change ${mine()}` }).click();
    const why = `Your doctor uses it together with what you say and other tests (${phone.slice(4)}).`;
    await row.getByLabel('What is it for?').fill(why);
    // Signed by an earlier run: then somebody has to say what happens to the old words.
    const wrong = row.getByRole('button', { name: /^They are wrong/ });
    if (await wrong.count()) await wrong.click();
    await row.getByRole('button', { name: 'Save as a draft' }).click();
    await expect(done(page)).toContainText('Saved');
    await expect(row).toContainText('Waits for a doctor');

    const name = `Reader ${[...phone.slice(5)].map((d) => 'abcdefghij'[Number(d)]).join('').replace(/^./, (c) => c.toUpperCase())}`;
    await page.getByLabel('First and last name').fill(name);
    await press(page, 'Make a link and a code');
    await expect(page.getByText('Look the number up in the register first, then tick the box.')).toBeVisible();
    await page.getByLabel('Registration number').fill('TEST 000 002');
    await page.getByLabel(/^I found this doctor/).check();
    await press(page, 'Make a link and a code');
    const box = page.getByRole('region', { name: 'Link and code' });
    await expect(box).toBeVisible();
    const link = (await box.innerText()).match(/https?:\/\/\S+\/reader\/[0-9a-f]{40}/)![0];
    const code = (await box.innerText()).match(/\b[A-Z0-9]{5}-[A-Z0-9]{5}\b/)![0];

    const doctor = await someone(browser);
    await doctor.goto(new URL(link).pathname);
    await expect(doctor).toHaveURL(/\/reader$/);
    await doctor.getByLabel('Code').fill('AAAAA-AAAAA');
    await press(doctor, 'Open it');
    await expect(doctor.getByText('does not fit', { exact: false })).toBeVisible();
    await looksRight(doctor, 'tw-door');
    await doctor.getByLabel('Code').fill(code);
    await press(doctor, 'Open it');
    await expect(doctor.getByRole('heading', { name: /texts? to read$/ })).toBeVisible();
    await looksRight(doctor, 'tw-read');
    // Goes through them until the own one comes.
    for (let i = 0; i < 50 && !(await doctor.getByRole('heading', { name: mine(), exact: true }).isVisible()); i++) {
        const now = await doctor.getByRole('heading', { level: 2 }).first().innerText();
        await press(doctor, 'Later');
        await expect(doctor.getByRole('heading', { level: 2 }).first()).not.toHaveText(now);
    }
    await expect(doctor.getByText(phone.slice(4), { exact: false })).toBeVisible();
    await press(doctor, 'No');
    await doctor.getByLabel('What is wrong?').fill('Too vague');
    await press(doctor, 'Back');
    await press(doctor, 'Change it');
    await doctor.getByLabel('What is it for?').fill(`${why} Ask if something is not clear.`);
    await looksRight(doctor, 'tw-change');
    await press(doctor, 'Sign my words');
    await expect(done(doctor)).toContainText('Signed');
    await press(doctor, 'Close');
    await expect(doctor.getByLabel('Code')).toBeVisible();

    await page.reload();
    await page.getByLabel('Find a test').fill(mine());
    await expect(row).toContainText(`Signed by ${name}`);
    await press(page, `Close the page of ${name}`);
    await expect(done(page)).toContainText('Closed');
});

test('a doctor of the centre chooses ready words, and a patient says that they are not clear', async ({ page, browser }) => {
    test.setTimeout(150_000);
    const [owner, patient] = [number(), number()];
    const centre = `Ready ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--letters=${patient}`, '--ready-words']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await expect(page.getByRole('navigation').first()).toBeVisible();
    await page.goto('/centre/tests/letters/words');
    await expect(page.getByRole('heading', { name: '2 of 4 tests have words' })).toBeVisible();
    await press(page, 'Ready words for Blood count');
    await expect(page.getByLabel('Words about Blood count')).toHaveValue('blood-count');
    await looksRight(page, 'tw-choose');
    await press(page, 'Use these words');
    await expect(done(page)).toContainText('Patients see these words from now on.');
    await expect(page.getByRole('heading', { name: '3 of 4 tests have words' })).toBeVisible();

    const home = await someone(browser);
    await signIn(home, patient);
    await home.getByLabel('Birth date').fill('1991-04-17');
    await home.getByRole('button', { name: 'Open' }).click();
    await home.goto('/me/results');
    await home.getByRole('button', { name: /^Sugar As it should be/ }).first().click();
    await expect(home.getByText('These explanations are drafts, not for real patients.', { exact: false })).toBeVisible();
    await press(home, 'I did not understand this');
    await looksRight(home, 'tw-patient');
    await press(home, 'There is a word that I do not know');
    await expect(done(home)).toContainText('We make these words better');
    await expect(home.getByRole('button', { name: 'I did not understand this' })).toBeVisible();
});
