import { execFileSync } from 'node:child_process';
import { expect, test, type Browser, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await expect(page.getByRole('navigation').first()).toBeVisible();
}
async function both(page: Page, browser: Browser) {
    const [owner, tech] = [number(), number()];
    const centre = `Bench ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--results=${tech}`]);
    const other = await someone(browser);
    await enter(other, tech, centre);
    await enter(page, owner, centre);
    return other;
}

test('a result cannot wait, one is typed by one person and released by another, and the doctor shows it', async ({ page: doctor, browser }) => {
    test.setTimeout(240_000);
    const tech = await both(doctor, browser);
    await menu(tech, 'Laboratory');
    await expect(tech.getByRole('heading', { name: '1 result needs a call now' })).toBeVisible();
    await looksRight(tech, 'bench-board');

    // The call: not without reading it back.
    await press(tech, 'Call now');
    await expect(tech.getByRole('heading', { name: 'Call now' })).toBeVisible();
    await looksRight(tech, 'bench-call');
    await tech.getByLabel('Who did you speak to?').fill('Dr Naledi Mokoena');
    await press(tech, 'Told');
    await expect(tech.getByText('Let the person say patient and value back to you')).toBeVisible();
    await tech.getByLabel('The person said patient and value back to me').check();
    await press(tech, 'Told');
    await expect(done(tech)).toContainText('Written down');

    // Type: a slip of the finger is stopped.
    await press(tech, 'Laboratory');
    await press(tech, /^To test/);
    await press(tech, 'Open Kidney and salts of Andries Fourie');
    await tech.getByLabel(/^Potassium/).fill('42');
    await tech.getByLabel(/^Sodium/).fill('139');
    await tech.getByLabel(/^Creatinine/).fill('96');
    await press(tech, 'Give it to a second person');
    await expect(tech.getByText('This is hardly possible.', { exact: false })).toBeVisible();
    await tech.getByLabel(/^Potassium/).fill('4.2');
    await looksRight(tech, 'bench-type');
    await press(tech, 'Give it to a second person');
    await expect(done(tech)).toContainText('Typed');
    await press(tech, /^To check/);
    await press(tech, 'Open Kidney and salts of Andries Fourie');
    await expect(tech.getByRole('heading', { name: 'Waits for a second person' })).toBeVisible();

    // The second person compares and releases.
    await menu(doctor, 'Laboratory');
    await press(doctor, /^To check/);
    await press(doctor, 'Open Kidney and salts of Andries Fourie');
    await press(doctor, 'Release it');
    await expect(doctor.getByText('Compare name, tube and values with the machine, then tick the box.')).toBeVisible();
    await doctor.getByLabel('Name, tube and values are the same as on the machine').check();
    await looksRight(doctor, 'bench-release');
    await press(doctor, 'Release it');
    await expect(done(doctor)).toContainText('Released');

    // The doctor who asked reads it, and lets the patient see it.
    await menu(doctor, 'Tests');
    await expect(doctor.getByRole('heading', { name: 'Results for you' })).toBeVisible();
    await looksRight(doctor, 'bench-letters');
    await press(doctor, 'Read Kidney and salts of Andries Fourie');
    await press(doctor, 'I have read it');
    await expect(done(doctor)).toContainText('off your list');
    await doctor.getByLabel(/^What does it mean/).fill('Your kidneys work a little slower than usual. Drink enough water. We test it again in 3 months.');
    await looksRight(doctor, 'bench-result');
    await press(doctor, 'Show it to the patient');
    await expect(done(doctor)).toContainText('The patient can see it');

    // A correction needs a reason, and the first number stays.
    await menu(tech, 'Laboratory');
    const path = new URL(doctor.url()).pathname.split('/').pop()!;
    await tech.goto(`/centre/bench/${path}`);
    await press(tech, 'Correct it');
    await tech.getByLabel(/^Potassium/).fill('5.6');
    await press(tech, 'Give it to a second person');
    await expect(tech.getByText('Write why it is corrected.', { exact: false })).toBeVisible();
    await tech.getByLabel(/^Why is it corrected/).fill('Read from the wrong line');
    await press(tech, 'Give it to a second person');
    await expect(done(tech)).toContainText('Typed');
    await doctor.goto(`/centre/bench/${path}`);
    await doctor.getByLabel('Name, tube and values are the same as on the machine').check();
    await press(doctor, 'Release it');
    await expect(done(doctor)).toContainText('Released');
    await doctor.goto(`/centre/tests/results/${path}`);
    await expect(doctor.getByText('The patient has seen a result that does not count any more.')).toBeVisible();
    await looksRight(doctor, 'bench-corrected');
});

test('a machine needs a good check, and a failed one closes it', async ({ page: owner, browser }) => {
    test.setTimeout(150_000);
    const tech = await both(owner, browser);
    await menu(tech, 'Laboratory');
    await press(tech, 'Machines and checks');
    await expect(tech.getByRole('heading', { name: '1 machine needs a check' })).toBeVisible();
    await press(tech, 'Check Blood cell counter');
    await tech.getByRole('textbox', { name: /^Haemoglobin control/ }).fill('11.9');
    await press(tech, 'Save the check');
    await expect(done(tech)).toContainText('The machine is right');
    await press(tech, 'Check Chemistry analyser');
    await tech.getByRole('textbox', { name: /^Low control/ }).fill('3.6');
    await tech.getByRole('textbox', { name: /^High control/ }).fill('6.1');
    await looksRight(tech, 'bench-check');
    await press(tech, 'Save the check');
    await expect(tech.getByText('It is outside the limits.', { exact: false })).toBeVisible();
    await tech.getByLabel(/^What do you do about it/).fill('New control opened, measured again');
    await press(tech, 'Save the check');
    await expect(tech.getByRole('alert').filter({ hasText: 'The machine is closed' }).or(done(tech).filter({ hasText: 'The machine is closed' })).first()).toBeVisible();
    await looksRight(tech, 'bench-machines');
    await tech.goto('/centre/bench');
    await looksRight(tech, 'bench-doubt');

    // The owner copies the ranges of the own laboratory.
    await menu(owner, 'Tests');
    await press(owner, 'Laboratories and tests');
    await press(owner, 'Result of Sugar');
    await looksRight(owner, 'bench-describe');
    await press(owner, 'Save it');
    await expect(owner.getByText('Compare it with the papers of your laboratory')).toBeVisible();
    await owner.getByLabel('Range from').fill('9');
    await owner.getByLabel('I have compared every number with the papers of our laboratory').check();
    await press(owner, 'Save it');
    await expect(owner.getByText('The numbers have to go up', { exact: false })).toBeVisible();
    await owner.getByLabel('Range from').fill('4.0');
    await press(owner, 'Save it');
    await expect(done(owner)).toContainText('Saved');
});
