import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await press(page, new RegExp(centre));
    await setUpSecondStep(page);
    await press(page, new RegExp(centre));
    await expect(page.getByRole('navigation').first()).toBeVisible();
}

test('a patient makes a card; a crew opens it, writes, and hands over once', async ({ page: crew, browser }) => {
    test.setTimeout(300_000);
    const [owner, medic, patient] = [number(), number(), number()];
    const centre = `Trips ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--trips=${medic}`]);

    // The card. Nothing stands on it before the patient writes it.
    const me = await someone(browser);
    await signIn(me, patient);
    await me.getByLabel('First name').fill('Naledi');
    await me.getByLabel('Last name').fill('Khoza');
    await me.getByLabel('Birth date').fill('1974-03-22');
    await press(me, 'Save this person');
    await press(me, 'Make an emergency card');
    await looksRight(me, 'trips-card-start');
    await press(me, 'Make the card');
    await me.locator('#add-allergies').fill('Penicillin, swollen face');
    await press(me, 'Add: You must not get');
    await me.locator('#add-medicines').fill('Made-up tablet A, 1 in the morning');
    await press(me, 'Add: You take');
    await press(me, 'Add a person to call');
    await me.getByLabel('Name', { exact: true }).fill('Bongani');
    await me.getByLabel('Who is it?').fill('my husband');
    await me.getByLabel('Phone', { exact: true }).fill('072 555 0301');
    await press(me, 'Save the card');
    await expect(me.getByText('Read the four points and tick them.')).toBeVisible();
    await me.getByLabel('I have read it, and I say yes').check();
    await looksRight(me, 'trips-card-write');
    await press(me, 'Save the card');
    await expect(done(me)).toContainText('The card is ready');
    await looksRight(me, 'trips-card');
    const code = await me.getByTestId('card-code').innerText();

    // The crew.
    await enter(crew, medic, centre);
    await menu(crew, 'Emergencies');
    await expect(crew.getByRole('heading', { name: '1 patient comes to us' })).toBeVisible();
    await looksRight(crew, 'trips-board');
    await press(crew, 'Begin a trip');
    await press(crew, 'Call came in');
    await press(crew, 'We drive there');
    await press(crew, 'With the patient');
    await expect(crew.getByRole('button', { name: 'We leave' }).first()).toBeVisible();
    await press(crew, 'Does not answer');
    await press(crew, 'What I did');
    await press(crew, 'Gave a shock');
    await expect(crew.getByRole('list', { name: 'Every tap' })).toContainText('Gave a shock');
    await crew.getByRole('listitem').filter({ hasText: 'Gave a shock' }).getByRole('button', { name: 'Take it back' }).click();
    await expect(crew.getByRole('listitem').filter({ hasText: 'Gave a shock' })).toContainText('taken back');
    await press(crew, 'Gave medicine');
    await crew.getByLabel('Which medicine, how much, and how?').fill('Made-up spray, 1 time, under the tongue');
    await press(crew, 'Gave medicine');
    await press(crew, 'Measured');
    await crew.getByLabel(/^Blood pressure, upper/).fill('104');
    await crew.getByLabel(/^Blood pressure, lower/).fill('66');
    await press(crew, 'Reacts to voice');
    await press(crew, 'Write it down');
    await expect(crew.getByRole('list', { name: 'Every tap' })).toContainText('Blood pressure 104/66 mmHg, Reacts to voice');
    await looksRight(crew, 'trips-write');
    await press(crew, 'Open the card');
    await expect(crew.getByText('Say why you open it. The patient sees the reason.')).toBeVisible();
    await press(crew, 'The person cannot answer');
    await crew.getByLabel('The 12 numbers of the card').fill(code);
    await press(crew, 'Open the card');
    await expect(done(crew)).toContainText('The card is open');
    await expect(crew.getByText('Penicillin, swollen face')).toBeVisible();
    await looksRight(crew, 'trips-card-open');
    await press(crew, 'Write it into the trip');
    await press(crew, 'It is this person');
    await expect(crew.getByRole('heading', { name: /^Naledi Khoza, \d+$/ })).toBeVisible();
    await press(crew, 'To another hospital');
    await press(crew, 'Show the code');
    const link = await crew.getByTestId('over-link').innerText();

    // A hospital without an account.
    const nurse = await someone(browser);
    await nurse.goto(link);
    await expect(nurse.getByRole('heading', { name: 'A crew brings you a patient' })).toBeVisible();
    await expect(nurse.getByText('Naledi')).toHaveCount(0);
    await looksRight(nurse, 'trips-over-who');
    await nurse.getByLabel('Your name').fill('Sister Dlamini');
    await nurse.getByLabel(/^Your work/).fill('Nurse');
    await nurse.getByLabel('Hospital or clinic').fill('City Hospital');
    await press(nurse, 'Read the handover');
    await expect(nurse.getByRole('heading', { name: /^Naledi Khoza/ })).toBeVisible();
    await expect(nurse.getByText('Allergies: Penicillin, swollen face.')).toBeVisible();
    await looksRight(nurse, 'trips-over');
    await press(nurse, 'I have read it, and I take over');
    await expect(done(nurse)).toContainText('You have taken over');

    // The crew sees the name by itself, and the patient sees who looked.
    await expect(crew.getByText('Sister Dlamini has taken over')).toBeVisible({ timeout: 25_000 });
    await looksRight(crew, 'trips-done');
    await me.reload();
    await expect(me.getByText(/^Themba Nkosi, Trips/)).toBeVisible();
});
