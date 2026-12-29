import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('a doctor signs, the pharmacist asks, both lists are compared, and the patient reads the list', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, doctor, patient, pharmacist] = [number(), number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    artisan('demo:centre', owner, centre, '--beds=', `--round=${doctor}`, '--nurse=', `--day=${patient}`, `--medicines=${pharmacist}`);

    // The pharmacist: the same word in medicine and allergy stands first.
    await come(page, pharmacist, centre);
    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Medicines', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'One patient: the same word in medicine and allergy' })).toBeVisible();
    await expect(page.getByRole('listitem').filter({ hasText: 'The same word stands in a medicine' }).first()).toBeVisible();
    await looksRight(page, 'med-board');
    await page.getByRole('button', { name: 'Read the points' }).or(page.getByRole('button', { name: 'Write the points' })).click();
    await expect(page.getByRole('heading', { name: 'Your points are in use' })).toBeVisible();
    await looksRight(page, 'med-points');
    await page.getByRole('button', { name: 'Medicines of the wards' }).click();
    await page.getByRole('button', { name: /^Open the medicines of/ }).first().click();
    await expect(page.getByText('This word stands in the allergies too: samplofen')).toBeVisible();
    await page.getByRole('button', { name: 'Ask about Samplofen' }).click();
    await page.getByRole('button', { name: 'Propose another dose' }).click();
    await page.getByLabel('Which dose, and why?').fill('Is there another one for pain?');
    await page.getByRole('button', { name: 'Send it to the doctor' }).click();
    await expect(page.getByText(/^Write where this dose comes from/)).toBeVisible();
    await page.getByRole('button', { name: 'Ask to stop it' }).click();
    await page.getByRole('button', { name: 'Send it to the doctor' }).click();
    await expect(done(page)).toContainText('The doctor sees it');
    const stay = new URL(page.url()).pathname;

    // The doctor stops it with a reason, and writes another one. A warning does not empty the form.
    const ward = await someone(browser);
    await come(ward, doctor, centre);
    await ward.goto('/centre/beds/medicines');
    await looksRight(ward, 'med-doctor');
    await ward.getByRole('button', { name: /^Open the medicines of/ }).first().click();
    await expect(ward.getByText(/^(Proposes another dose|Question):/).first()).toBeVisible();
    await looksRight(ward, 'med-asked');
    await ward.goto(stay);
    await ward.getByRole('button', { name: 'Stop Samplofen now' }).click();
    await ward.getByLabel('Why does it stop?').fill('The allergy is real');
    await ward.getByRole('button', { name: 'Stop this medicine' }).click();
    await expect(done(ward)).toContainText('Stopped');
    await ward.getByRole('button', { name: 'New medicine' }).click();
    const write = async (name: string) => { await ward.getByLabel('Name of the medicine').fill(name); };
    await write('Samplofen');
    await ward.getByLabel(/^Strength/).fill('200 mg');
    await ward.getByLabel('What is it?').selectOption({ label: 'Tablet' });
    await ward.getByLabel('Schedule on the box').selectOption({ label: 'Schedule 2' });
    await ward.getByLabel(/^How much each time/).fill('1 tablet');
    await ward.getByLabel('How is it given?').selectOption({ label: 'By mouth' });
    await ward.getByRole('button', { name: 'Medicine 1: Each day, at these times' }).click();
    await ward.getByLabel('Medicine 1, time 1', { exact: true }).fill('08:00');
    await ward.getByRole('button', { name: 'Medicine 1: one more time' }).click();
    await ward.getByLabel('Medicine 1, time 2', { exact: true }).fill('20:00');
    await expect(ward.getByText('1 tablet, by mouth. Each day at 08:00 and 20:00')).toBeVisible();
    await looksRight(ward, 'med-write');
    const pin = ward.getByLabel('Your PIN at the signature service');
    const tick = ward.getByRole('checkbox', { name: /^This is the right person/ });
    await tick.click();
    await pin.fill('1234');
    await ward.getByRole('button', { name: 'Sign', exact: true }).click();
    await expect(ward.getByText('Allergy: “samplofen” stands in the allergies too')).toBeVisible();
    await expect(ward.getByRole('button', { name: 'Sign', exact: true })).toBeDisabled();
    await expect(ward.getByLabel(/^Strength/)).toHaveValue('200 mg');
    await write('Demozol');
    await tick.click();
    await pin.fill('1234');
    await ward.getByRole('button', { name: 'Sign', exact: true }).click();
    await expect(done(ward)).toContainText('Signed');
    await expect(ward.getByRole('heading', { name: 'Demozol 200 mg' })).toBeVisible();

    // The pharmacist writes the list from home, with the doctor who decided.
    await page.reload();
    await page.getByRole('button', { name: 'Demozol is fine' }).click();
    await expect(done(page)).toContainText('Looked at');
    await page.getByRole('button', { name: 'From home' }).click();
    await page.getByLabel('Name', { exact: true }).fill('Demozol');
    await page.getByRole('button', { name: 'Read from the boxes' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await page.getByRole('button', { name: 'Answer: Demozol' }).click();
    await page.getByRole('button', { name: 'Goes on here' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Choose the doctor who decided this.')).toBeVisible();
    await page.getByRole('button', { name: 'Dr Lindiwe Khumalo' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByText('Every line has an answer.')).toBeVisible();
    await page.getByRole('button', { name: 'Read from the boxes' }).click();
    await page.getByRole('button', { name: 'Both lists are compared' }).click();
    await expect(done(page)).toContainText('Both lists are compared');
    await looksRight(page, 'med-one');
    await page.getByRole('button', { name: 'Print the medicine list' }).click();
    await expect(page.getByText('Signature of the doctor')).toBeVisible();
    await looksRight(page, 'med-paper');

    // The patient reads what a person has released.
    const home = await someone(browser);
    await signIn(home, patient);
    const day = execFileSync('php', ['artisan', 'tinker', '--execute', `echo App\\Identity\\Account::forPhone(App\\Identity\\Phone::from('${patient}'))->people()->sole()->birth_date;`]).toString().trim();
    await home.getByLabel('Your birth date').fill(day.slice(0, 10));
    await home.getByRole('button', { name: 'Open', exact: true }).click();
    await home.getByRole('button', { name: 'My medicines from the hospital' }).click();
    await expect(home.getByRole('heading', { name: 'You get 3 medicines in hospital' })).toBeVisible();
    await expect(home.getByText('This list is not a prescription.')).toBeVisible();
    await looksRight(home, 'med-mine');
});
