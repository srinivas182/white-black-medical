import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Claims');
    await press(page, /^Papers and letters/);
    await expect(page.getByRole('heading', { name: 'Papers and letters' }).first()).toBeVisible();
}

// A computer in New York: every morning it is still yesterday there. The day at the centre counts.
test.use({ timezoneId: 'America/New_York' });

test('papers go out after two yeses, a medical aid looks once, and a letter asks again', async ({ page: doctor, browser }) => {
    test.setTimeout(420_000);
    const [owner, clerk, mother] = [number(), number(), number()];
    const centre = `Proof ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--claims=${clerk}`, '--link', '--answers', `--money=${mother}`, '--proof']);

    // The person who treated writes a short report, and releases it.
    await enter(doctor, owner, centre);
    await press(doctor, 'Open the papers of Thabiso Khoza');
    await expect(doctor.getByText('Nothing leaves yet.')).toBeVisible();
    await expect(doctor.getByText('Better. Dry cough at night only')).toBeVisible();
    await doctor.getByLabel(/^Your answer/).fill('The cough was still there at night after four days. I looked again and changed the medicine.');
    await doctor.getByRole('checkbox', { name: /^I have looked/ }).check();
    await looksRight(doctor, 'proof-doctor');
    await press(doctor, 'Release it');
    await expect(done(doctor)).toContainText('Released');
    await expect(doctor.getByText('The patient has not said yes yet.')).toBeVisible();

    // The mother reads it first, and says yes.
    const patient = await someone(browser);
    await signIn(patient, mother);
    await patient.getByLabel('Your birth date').fill('1989-06-14');
    await press(patient, 'Open');
    await expect(patient.getByLabel('Your birth date')).toHaveCount(0);
    await patient.goto('/me/money');
    await patient.getByRole('button', { name: /Read and decide/ }).first().click();
    await expect(patient.getByText('The cough was still there at night')).toBeVisible();
    await looksRight(patient, 'proof-patient');
    await press(patient, 'Yes, they may');
    await expect(done(patient)).toContainText('Your yes is written down');

    // The desk lets one person look. Link and code are shown once.
    const desk = await someone(browser);
    await enter(desk, clerk, centre);
    await expect(desk.getByRole('heading', { name: '1 question of medical aids' })).toBeVisible();
    await looksRight(desk, 'proof-board');
    await press(desk, 'Open the papers of Thabiso Khoza');
    await press(desk, 'Let them look here');
    await desk.getByLabel(/^Who may look/).fill('Sam Reader');
    await press(desk, 'Let this person look');
    await expect(done(desk)).toContainText('The page is open');
    const box = desk.getByRole('region', { name: 'Link and code' });
    const link = (await box.getByText(/\/scheme\/[0-9a-f]{40}/).textContent())!.trim();
    const code = (await box.getByText(/^[A-Z0-9]{5}-[A-Z0-9]{5}$/).textContent())!.trim();
    await looksRight(desk, 'proof-open');

    // Outside: no account, only this.
    const aid = await someone(browser);
    await aid.goto(new URL(link).pathname);
    await expect(aid).toHaveURL(/\/scheme$/);
    await aid.getByLabel('Code').fill('AAAAA-AAAAA');
    await press(aid, 'Open it');
    await expect(aid.getByText('The code does not fit to this link.')).toBeVisible();
    await looksRight(aid, 'proof-scheme-door');
    await aid.getByLabel('Code').fill(code);
    await press(aid, 'Open it');
    await expect(aid.getByRole('heading', { name: 'Thabiso Khoza' })).toBeVisible();
    await looksRight(aid, 'proof-scheme');
    await press(aid, 'A short report of who treated');
    await expect(aid.getByText('The cough was still there at night')).toBeVisible();
    await looksRight(aid, 'proof-scheme-paper');
    await press(aid, 'Back');
    await aid.getByLabel('Your question').fill('Was the medicine changed on that day?');
    await press(aid, 'Send the question');
    await expect(done(aid)).toContainText('Your question is at the centre');
    await expect(aid.getByText('No answer yet.')).toBeVisible();

    // The patient sees who looked, and closes it.
    await patient.reload();
    await expect(patient.getByText('Sam Reader')).toBeVisible();
    await expect(patient.getByRole('list', { name: 'Who looked' }).getByRole('listitem')).toHaveCount(3);
    await looksRight(patient, 'proof-looks');
    await desk.reload();
    await press(desk, 'Answer: Was the medicine changed on that day?');
    await desk.getByLabel('Your answer').fill('Yes, on that day.');
    await press(desk, 'Answer');
    await expect(done(desk)).toContainText('Answered');
    await press(patient, 'Stop it');
    await expect(done(patient)).toContainText('Your no is written down');
    await aid.reload();
    await expect(aid.getByRole('heading', { name: 'Papers for one claim' })).toBeVisible();

    // They paid nothing, 41 days after the claim. A letter asks again.
    await press(desk, 'The claim');
    await menu(desk, 'Claims');
    await press(desk, /^Send and read answers/);
    await desk.getByRole('button', { name: /^Open the answer for Fatima Ebrahim/ }).filter({ visible: true }).first().click();
    await press(desk, 'Open');
    await expect(desk.getByText(/That is 41 days/)).toBeVisible();
    await expect(desk.getByRole('checkbox', { name: /^They answered too late/ })).not.toBeChecked();
    await desk.getByRole('checkbox', { name: /^They answered too late/ }).check();
    await desk.getByLabel(/^Your own words/).fill('Please answer within the time of the law.');
    await looksRight(desk, 'proof-write');
    await press(desk, 'Write the letter');
    await expect(desk.getByRole('heading', { name: 'Please look at this claim again' })).toBeVisible();
    await press(desk, 'Sign the letter');
    await expect(desk.getByText('Read it first, and then tick it.')).toBeVisible();
    await desk.getByRole('checkbox', { name: /every sentence is true/ }).check();
    await looksRight(desk, 'proof-letter');
    await press(desk, 'Sign the letter');
    await expect(done(desk)).toContainText('The letter is signed');
    await press(desk, 'I sent it by hand');
    await press(desk, 'By post or email');
    await press(desk, 'It is sent');
    await expect(desk.getByText('They look again')).toBeVisible();
    await press(desk, 'They answered');
    await desk.getByLabel(/^How much do they pay now/).fill('200');
    await desk.getByLabel('What do they say?').fill('We pay a part now');
    await press(desk, 'Write it down');
    await expect(desk.getByText('They pay a part')).toBeVisible();
    await looksRight(desk, 'proof-result');
});
