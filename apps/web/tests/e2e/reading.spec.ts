import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();
async function enter(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    const place = page.getByRole('button', { name: new RegExp(centre) });
    await place.click();
    await setUpSecondStep(page);
    await place.click();
    await expect(page.getByRole('navigation').first()).toBeVisible();
}

test('a radiologist compares, speaks and signs; the doctor acts; the patient reads it', async ({ page: reader, browser }) => {
    test.setTimeout(300_000);
    const [owner, radio, patient] = [number(), number(), number()];
    const centre = `Reading ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--letters=${patient}`, `--reading=${radio}`]);

    // What waits. A finding that nobody has confirmed stands before everything else.
    await enter(reader, radio, centre);
    await menu(reader, 'Imaging');
    await press(reader, 'Read pictures');
    await expect(reader.getByRole('heading', { name: '1 finding is not confirmed' })).toBeVisible();
    await expect(reader.getByText('Fell off a horse, pain when breathing')).toBeVisible();
    await looksRight(reader, 'reading-list');
    await press(reader, 'Open Karabo Maseko');
    await press(reader, 'I called a doctor');
    await reader.getByLabel(/^Whom did you call/).fill('Dr Naledi Mokoena');
    await looksRight(reader, 'reading-urgent');
    await press(reader, 'Knows it now');
    await expect(done(reader)).toContainText('Written down');
    await expect(reader.getByText('Could not wait. Confirmed')).toBeVisible();

    // One picture beside the one from a year ago.
    await menu(reader, 'Imaging');
    await press(reader, 'Read pictures');
    await press(reader, 'Read Andries Botha, Knee, left');
    await expect(reader.getByText('Only to look at, not for a diagnosis.')).toBeVisible();
    await expect(reader.getByAltText('Now: Knee, left')).toBeVisible();
    await expect(reader.getByAltText(/^Before: Knee, left/)).toBeVisible();
    await expect(reader.getByText('What the report said then:')).toBeVisible();
    await looksRight(reader, 'reading-compare');
    await press(reader, 'Larger');
    await expect(reader.getByRole('region', { name: /^Now: Knee, left, larger/ })).toBeVisible();
    await press(reader, 'Whole picture');
    const viewer = reader.waitForEvent('popup');
    await reader.getByRole('link', { name: 'Open in the licensed viewer' }).click();
    const other = await viewer;
    await expect(other.getByRole('heading', { name: /^Here a licensed viewer would open order/ })).toBeVisible();
    await other.close();

    // Short words become a draft. Each line is looked at.
    await press(reader, 'Speak, and get a draft');
    await expect(reader.getByRole('button', { name: /Listen during the visit/ })).toHaveCount(0);
    await reader.getByRole('button', { name: /^Type it quickly/ }).click();
    await reader.getByLabel(/^What do you see/).fill('The right knee has some fluid in the joint. There is no break. In conclusion, fluid after a fall, and nothing is broken.');
    await press(reader, 'Write the draft');
    await expect(reader.getByRole('heading', { name: 'Check the draft' })).toBeVisible({ timeout: 20_000 });
    await expect(reader.getByRole('heading', { name: 'What was seen' })).toBeVisible();
    await looksRight(reader, 'reading-draft');
    await reader.getByRole('region', { name: 'Draft by the computer' }).getByRole('button', { name: /^(Use|Take|Put)/ }).click();
    await expect(reader.getByRole('textbox', { name: 'What was seen' })).toHaveValue(/right knee/);
    await press(reader, 'Sign the report');
    await expect(reader.getByText('Can it wait, or not?')).toBeVisible();
    await reader.getByRole('button', { name: /^It can wait/ }).click();
    await press(reader, 'In a licensed viewer');
    await press(reader, 'Sign the report');
    // The wrong side, and an older picture that nobody compared.
    await expect(reader.getByText('The order says left, your words only say right.')).toBeVisible();
    await expect(reader.getByText(/^There is an older picture of the same part/)).toBeVisible();
    await looksRight(reader, 'reading-doubts');
    await reader.getByRole('textbox', { name: 'What was seen' }).fill('The left knee has some fluid in the joint. There is no break.');
    await reader.getByRole('checkbox', { name: /^Knee, left/ }).first().check();
    await press(reader, 'Sign the report');
    await expect(done(reader)).toContainText('Signed');
    await expect(reader.getByRole('heading', { name: '1 urgent picture waits' })).toBeVisible();

    // The doctor who asked reads it, and shows it to the patient in own words.
    const doctor = await someone(browser);
    await enter(doctor, owner, centre);
    await menu(doctor, 'Follow-up');
    await expect(doctor.getByRole('heading', { name: 'Reports about pictures' })).toBeVisible();
    await looksRight(doctor, 'reading-follow');
    await press(doctor, 'Read the report about Andries Botha, Knee, left');
    await expect(doctor.getByText(/Signed by Dr Lerato Dube, radiologist, MP 0000000/)).toBeVisible();
    await expect(doctor.getByText(/A computer wrote the first draft/)).toBeVisible();
    await press(doctor, 'I have read it');
    await expect(done(doctor)).toContainText('Written down');
    await doctor.getByRole('button', { name: /^A little different, and that is fine/ }).click();
    await doctor.getByLabel(/^What does it mean/).fill('Nothing is broken. There is a little water in your knee. Rest it for a week.');
    await press(doctor, 'Nothing to do now');
    await looksRight(doctor, 'reading-show');
    await press(doctor, 'Show it to the patient');
    await expect(done(doctor)).toContainText('The patient sees it now');

    // A correction is a new version, and the old one stays.
    await press(reader, /^Open the report about Andries Botha, Knee, left/);
    await press(reader, 'Correct the report');
    await reader.getByLabel('What was wrong, or what is new?').fill('Looked again with more light');
    await reader.getByLabel(/^Conclusion/).fill('Fluid after a fall. A small break cannot be ruled out.');
    await reader.getByRole('button', { name: /^It can wait/ }).click();
    await press(reader, 'In a licensed viewer');
    await press(reader, 'Sign the report');
    await expect(done(reader)).toContainText('Signed');
    await press(reader, /^Open the report about Andries Botha, Knee, left.*/);
    await expect(reader.getByText('Older versions (1). They do not count any more')).toBeVisible();

    // The patient.
    const home = await someone(browser);
    await signIn(home, patient);
    await home.getByLabel('Birth date').fill('1991-04-17');
    await home.getByRole('button', { name: 'Open' }).click();
    await home.goto('/me/results');
    await expect(home.getByRole('heading', { name: 'X-rays and scans' })).toBeVisible();
    await looksRight(home, 'reading-mine');
    await home.getByRole('button', { name: /^Chest/ }).click();
    await expect(home.getByText('Your lungs look good.', { exact: false })).toBeVisible();
    await expect(home.getByRole('heading', { name: 'The report for your doctor' })).toBeVisible();
    await looksRight(home, 'reading-patient');
});
