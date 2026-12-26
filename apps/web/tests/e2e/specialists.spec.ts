import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
const inDays = (n: number) => { const d = new Date(); d.setDate(d.getDate() + n); return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`; };
const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).click();

async function open(page: Page, more: string[]) {
    const owner = number();
    const centre = `Special ${owner.slice(4)}`;
    artisan('demo:centre', owner, centre, ...more);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}
/** On a phone one corner of the mouth is open at a time. */
async function tooth(page: Page, corner: string, n: number) {
    const pick = page.getByRole('button', { name: new RegExp(`^${corner}`) });
    if (await pick.isVisible()) await pick.click();
    await page.getByRole('button', { name: new RegExp(`^Tooth ${n},`) }).filter({ visible: true }).click();
}

test('a dentist writes down a tooth, makes a plan, asks, and does the right tooth', async ({ page }) => {
    test.setTimeout(240_000);
    await open(page, ['--specialists']);
    await menu(page, 'Teeth');
    await expect(page.getByRole('heading', { name: /said yes and has no visit/ })).toBeVisible();
    await looksRight(page, 'teeth-board');
    await press(page, 'Open Johan Botha');
    await expect(page.getByRole('heading', { name: 'Two holes and a cleaning' })).toBeVisible();
    await tooth(page, 'Lower left', 37);
    await press(page, 'Write it down');
    await expect(page.getByText('Choose what you see.')).toBeVisible();
    await press(page, 'Decay');
    await press(page, 'See: Biting side');
    await looksRight(page, 'teeth-file');
    await press(page, 'Write it down');
    await expect(done(page)).toContainText('Tooth 37 is written down');

    // The wrong number stops it, the right one goes on.
    await press(page, 'Done: Filling, tooth 26');
    await page.getByLabel('Type the number of the tooth you treated').fill('16');
    await page.getByLabel(/I looked at the plan/).check();
    await press(page, 'It is done');
    await expect(page.getByRole('alert').filter({ hasText: 'The plan says 26' })).toBeVisible();
    await page.getByLabel('Type the number of the tooth you treated').fill('26');
    await press(page, 'It is done');
    await expect(done(page)).toContainText('It is done');

    // A new plan from the tooth, which is still open
    await press(page, 'Put in a plan');
    await page.getByLabel('Name of the plan').fill('Filling at the back');
    await page.getByLabel('What to do').selectOption('filling');
    await expect(page.getByText('lower left, second big back tooth')).toBeVisible();
    await page.getByLabel('Service with its price').selectOption({ label: 'Tooth filling, R780' });
    await press(page, 'Save the plan');
    await expect(page.getByText('Write what else is possible, also doing nothing.')).toBeVisible();
    await page.getByLabel(/What else is possible/).fill('Wait and look again in three months.');
    await page.getByLabel('What can go wrong?').fill('It can be sensitive for some days.');
    await looksRight(page, 'teeth-plan');
    await press(page, 'Save the plan');
    await expect(done(page)).toContainText('The plan is saved');
    await press(page, 'Show it at the desk');
    await expect(done(page)).toContainText('The price stands still now');
    await page.getByRole('button', { name: 'Paper' }).first().click();
    await expect(page.getByRole('heading', { name: 'Plan and price' })).toBeVisible();
    await looksRight(page, 'teeth-paper');
    await press(page, 'Back');
    await press(page, 'Write down the answer');
    await looksRight(page, 'teeth-answer');
    await press(page, 'Write down the answer');
    await expect(done(page)).toContainText('The patient said yes');
});

test('an optometrist gets a second look, signs glasses, and measures them', async ({ page }) => {
    test.setTimeout(240_000);
    await open(page, ['--specialists']);
    await menu(page, 'Eyes');
    await expect(page.getByRole('heading', { name: '2 orders need you' })).toBeVisible();
    await looksRight(page, 'eyes-board');
    await press(page, 'Open Johan Botha');
    await press(page, 'I measured them');
    await press(page, 'Ready to collect');
    await expect(page.getByRole('alert').filter({ hasText: 'First measure both lenses' })).toBeVisible();
    await page.getByLabel('I measured both lenses, and they fit').check();
    await press(page, 'Ready to collect');
    await expect(done(page)).toContainText('Ready to collect');

    await menu(page, 'Eyes');
    await press(page, 'Open Ayesha Patel');
    await looksRight(page, 'eyes-file');
    await press(page, 'New eye test');
    await page.getByLabel('Why does the patient come?').fill('Headache');
    for (const [eye, sign, size] of [['Right eye', 'plus', '2,5'], ['Left eye', 'minus', '1.75']] as const) {
        await page.getByLabel(`${eye}, Sphere`, { exact: true }).fill(size);
        await press(page, `${eye}, Sphere: ${sign}`);
        await page.getByLabel(`${eye}, Nose to pupil`).fill('31');
    }
    await page.getByLabel('Right eye, Cylinder', { exact: true }).fill('0.5');
    await press(page, 'Right eye, Cylinder: minus');
    await press(page, 'Save the test');
    await expect(page.getByText('A cylinder needs an axis from 1 to 180.')).toBeVisible();
    await page.getByLabel('Right eye, Axis').fill('175');
    await press(page, 'Save the test');
    await expect(page.getByText('One eye is plus and the other is minus: right +2.50, left -1.75.')).toBeVisible();
    await looksRight(page, 'eyes-doubt');
    await press(page, 'Right eye, Sphere: minus');
    await press(page, 'Save the test');
    await expect(done(page)).toContainText('The test is saved');
    await press(page, 'Prescribe glasses');
    await press(page, 'For far');
    await page.getByLabel('Make and kind of the lens').fill('Clear plastic 1.6');
    await press(page, 'Make the prescription');
    await expect(page.getByText(/^Compare each number with your test/)).toBeVisible();
    await page.getByLabel(/^I compared each number/).check();
    await press(page, 'Make the prescription');
    await expect(done(page)).toContainText('Print it and sign by hand');
    await expect(page.getByRole('article', { name: 'Prescription for glasses' })).toContainText('−2.50');
    await looksRight(page, 'eyes-paper');
    await press(page, 'Back');
    await page.getByRole('button', { name: /^Order glasses/ }).first().click();
    await page.getByLabel('Frame', { exact: true }).fill('Green frame 49');
    await page.getByLabel('Who makes them?').fill('Vaal Lens Laboratory');
    await page.getByLabel('When should they be here?').fill(inDays(7));
    await press(page, 'Write down the order');
    await expect(done(page)).toContainText('The order is written down');
});

test('a therapist looks at pain at home, and a patient answers a plan and does the exercises', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const phone = number();
    await open(page, [`--treated=${phone}`]);
    await menu(page, 'Therapy');
    await expect(page.getByRole('heading', { name: '1 patient has pain at home' })).toBeVisible();
    await looksRight(page, 'therapy-board');
    await press(page, 'Open Lerato Khumalo');
    await expect(page.getByRole('heading', { name: 'Pain 7 at home' })).toBeVisible();
    await looksRight(page, 'therapy-file');
    await press(page, 'I looked at it');
    await page.getByLabel('What did you do about it?').fill('Called her. Half as far for a week.');
    await press(page, 'Open the exercises again');
    await expect(done(page)).toContainText('The exercises are open again');
    await press(page, 'Write down a session');
    await page.getByRole('textbox', { name: /^Bend of the knee/ }).fill('104');
    await press(page, 'Pain 2');
    await page.getByLabel('What did you do?').fill('Stairs, three steps.');
    await looksRight(page, 'therapy-session');
    await press(page, 'Save the session');
    await expect(done(page)).toContainText('The session is written down');
    await expect(page.getByText('6 of 10')).toBeVisible();
    await press(page, 'Change Slow bend');
    await page.getByLabel('How often and how long').fill('5 times');
    await press(page, 'Save the exercise');
    await expect(page.getByText('5 times. Each day')).toBeVisible();
    // A new plan for somebody else
    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Ayesha Patel' }).filter({ visible: true }).first().click();
    await expect(page.getByRole('heading', { name: 'Specialists' })).toBeVisible();
    await looksRight(page, 'special-cards');
    await page.getByRole('button', { name: /^Therapy No plan now/ }).click();
    await press(page, 'Begin the plan');
    await expect(page.getByText('Choose the kind of therapy.')).toBeVisible();
    await press(page, 'Speech and hearing therapy');
    for (const [label, text] of [['What did you find?', 'Stutters since childhood.'], ['What does the patient want to do again?', 'Speak on the phone'], [/^What do you measure/, 'Words without a stop'], [/^Counted in/, 'words'], ['Now', '12'], ['The goal', '40']] as const) await page.getByLabel(label, typeof label === 'string' ? { exact: true } : {}).fill(text);
    await press(page, 'Pain 5');
    await page.getByLabel(/^I explained it and asked/).check();
    await looksRight(page, 'therapy-new');
    await press(page, 'Begin the plan');
    await expect(done(page)).toContainText('The plan has begun');

    // The patient at home
    const home = await someone(browser);
    await signIn(home, phone);
    await home.waitForURL((u) => !u.pathname.includes('sign-in'));
    if (await home.getByLabel(/^Birth date|^Day$/).first().isVisible().catch(() => false)) throw new Error('The door asks for a birth date');
    await home.goto('/me/treatment');
    if (home.url().includes('/me/door')) { await home.getByLabel('Birth date').fill('1991-04-17'); await home.getByRole('button', { name: 'Open' }).click(); await home.goto('/me/treatment'); }
    await expect(home.getByRole('heading', { name: '1 plan waits for your answer' })).toBeVisible();
    await looksRight(home, 'me-treatment');
    await press(home, 'Yes, I want this');
    await expect(home.getByText('You say yes to all of it, and to the price of R1 470.')).toBeVisible();
    await press(home, 'Yes, I am sure');
    await expect(done(home)).toContainText('You said yes');
    await press(home, 'Write down: Slow bend');
    await press(home, 'Pain 8');
    await press(home, 'A part of it');
    await expect(home.getByText('Stop the exercises now')).toBeVisible();
    await looksRight(home, 'me-pain');
});
