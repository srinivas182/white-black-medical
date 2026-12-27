import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    const place = page.getByRole('button', { name: new RegExp(centre) });
    await place.click();
    await setUpSecondStep(page);
    await place.click();
}

test('from the order to the dose: a stop, a doctor who decides, and the register', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, radio] = [number(), number()];
    const centre = `Pictures ${owner.slice(4)}`;
    artisan('demo:centre', owner, centre, `--imaging=${radio}`);

    await enter(page, radio, centre);
    await menu(page, 'Imaging');
    await expect(page.getByRole('heading', { name: '1 person waits for a doctor' })).toBeVisible();
    await looksRight(page, 'imaging');
    // An urgent one gets the first free time.
    await page.getByRole('button', { name: 'Give a time: Sizwe Mokoena, Chest' }).click();
    const free = page.getByLabel(/^Time on/);
    // Late in the evening the day has no free time any more.
    if ((await free.locator('option').count()) === 1) { await page.getByRole('button', { name: 'Look at the next day' }).click(); await expect(free.locator('option').nth(1)).toBeAttached(); }
    await free.selectOption({ index: 1 });
    await page.getByRole('button', { name: 'Give this time' }).click();
    await expect(done(page)).toContainText('It has a time');
    await page.getByRole('button', { name: /^Open Sizwe Mokoena, Chest/ }).first().click();
    await page.getByRole('button', { name: 'Yes, is here' }).click();
    await expect(done(page)).toContainText('Is here');
    await page.getByRole('button', { name: 'Nothing speaks against it' }).click();
    await expect(page.getByText('Type the birth date that the patient says.')).toBeVisible();
    await page.getByLabel('Birth date that the patient says').fill('2001-03-08');
    await page.getByRole('button', { name: 'Said name and birth date' }).click();
    await page.getByLabel(/The patient said which part/).check();
    await page.getByRole('button', { name: /last weeks.*: No$/ }).click();
    await looksRight(page, 'imaging-ask');
    await page.getByRole('button', { name: 'Nothing speaks against it' }).click();
    await expect(done(page)).toContainText('May go in');
    await page.getByLabel(/How many pictures, all of them/).fill('2');
    await page.getByRole('button', { name: 'The picture is made' }).click();
    await expect(page.getByText('Type what the machine shows, or tick that it shows nothing.')).toBeVisible();
    await page.getByLabel(/Dose times area/).fill('11,2');
    await page.getByRole('button', { name: 'The picture is made' }).click();
    await expect(done(page)).toContainText('Written down');
    await expect(page.getByText('112 mGy·cm²')).toBeVisible();
    await page.getByLabel('File of the picture').setInputFiles('resources/demo/sunrise.png');
    await expect(done(page)).toContainText('The picture is here');
    await expect(page.getByAltText('Picture 1: Chest')).toBeVisible();

    // Who made one before: with a picture.
    await menu(page, 'Imaging');
    await page.getByRole('button', { name: 'Register of radiation' }).click();
    await expect(page.getByRole('heading', { name: 'Usual dose, compared with your level' })).toBeVisible();
    await looksRight(page, 'imaging-register');
    await page.getByRole('button', { name: /^Open Botha, Andries, Knee/ }).filter({ visible: true }).click();
    await expect(page.getByAltText('Picture 1: Knee, left')).toBeVisible();
    await looksRight(page, 'imaging-made');
    await menu(page, 'Imaging');
    await page.getByRole('button', { name: 'Machines and pictures' }).click();
    await expect(page.getByText('Could you be pregnant?')).toBeVisible();
    await looksRight(page, 'imaging-setup');

    // The doctor sees who waits, and decides.
    const doctor = await someone(browser);
    await enter(doctor, owner, centre);
    await menu(doctor, 'Imaging');
    await doctor.getByRole('button', { name: 'Open Karabo Maseko', exact: true }).click();
    await expect(doctor.getByRole('heading', { name: 'A doctor decides' })).toBeVisible();
    await doctor.getByRole('button', { name: 'Save the decision' }).click();
    await expect(doctor.getByText('Go on, or not?')).toBeVisible();
    await doctor.getByRole('button', { name: 'Do not make it' }).click();
    await doctor.getByLabel('Why?').fill('First a test, and ultrasound');
    await looksRight(doctor, 'imaging-decide');
    await doctor.getByRole('button', { name: 'Save the decision' }).click();
    await expect(done(doctor)).toContainText('No picture is made');

    // And orders another one from the file of the patient.
    await doctor.getByRole('button', { name: 'All pictures of Karabo Maseko' }).click();
    await doctor.getByRole('button', { name: 'Ultrasound', exact: true }).click();
    await doctor.getByRole('button', { name: 'Belly', exact: true }).click();
    await doctor.getByLabel('Why, and what do you want to know?').fill('Pain in the hip, may be pregnant');
    await looksRight(doctor, 'imaging-order');
    await doctor.getByRole('button', { name: 'Order', exact: true }).click();
    await expect(done(doctor)).toContainText('is written down');
    await doctor.context().close();
});
