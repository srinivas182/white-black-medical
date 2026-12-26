import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone, freeNow } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
const enter = async (page: Page, phone: string, name: string) => {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(name) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(name) }).click();
};
/** The patient of the demo types the birth date once. */
const patientIn = async (page: Page, phone: string) => {
    await signIn(page, phone);
    await page.getByLabel('Your birth date').fill('1991-04-17');
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(page.getByLabel('Your birth date')).toHaveCount(0);
};

test('a solo doctor sets online hours, is available now, and a patient goes in at once', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, phone] = [number(), number()];
    const centre = `Solo ${owner.slice(4)}`;
    artisan('demo:centre', owner, centre, '--online', '--ahead', `--call=${phone}`);
    freeNow(centre);
    await enter(page, owner, centre);
    await menu(page, 'Online');
    await looksRight(page, 'hours-online');
    await page.getByRole('button', { name: 'My hours' }).click();
    await expect(page.getByRole('heading', { name: /free times in the next 7 days/ })).toBeVisible();
    await page.getByRole('button', { name: 'Add a time on Tuesday' }).click();
    await page.getByLabel('Tuesday, to, line 1').fill('17:00');
    await page.getByRole('button', { name: 'Save my online hours' }).click();
    await expect(page.getByText('Check Tuesday: the end must be after the start.', { exact: false })).toBeVisible();
    await page.getByLabel('Tuesday, to, line 1').fill('21:00');
    await page.getByRole('button', { name: 'Save my online hours' }).click();
    await expect(done(page)).toContainText('Your online hours are saved');
    await page.getByRole('group', { name: 'Ways to talk for Video visit' }).getByRole('button', { name: /^Only write/ }).click();
    await expect(done(page)).toContainText('Video visit is saved');
    await page.getByRole('button', { name: 'Video visit', exact: true }).click();
    await page.getByRole('button', { name: '2 hours' }).click();
    await looksRight(page, 'hours');
    await page.getByRole('button', { name: 'I am available now' }).click();
    await expect(done(page)).toContainText('You are available now');
    await looksRight(page, 'hours-now');

    const patient = await someone(browser);
    await patientIn(patient, phone);
    await patient.goto(`/me/book?find=${encodeURIComponent(centre)}`);
    await expect(patient.getByText('Free now').first()).toBeVisible();
    await looksRight(patient, 'now-places');
    await patient.getByRole('button', { name: `Book at ${centre}` }).first().click();
    await patient.getByRole('button', { name: /^Dr Naledi Mokoena.*R420/ }).click();
    await patient.getByLabel('Why do you come?').fill('Fever since last night');
    await looksRight(patient, 'now-book');
    await patient.getByRole('button', { name: 'Go in now' }).click();
    await expect(patient.getByRole('button', { name: /^Voice/ })).toBeVisible();
    await expect(patient.getByRole('button', { name: /^Only write/ })).toHaveCount(0);
    await patient.getByRole('button', { name: /^Voice/ }).click();
    await patient.getByLabel(/^Where are you now/).fill('12 Vilakazi Street, Soweto');
    await patient.getByRole('checkbox', { name: /^I have read this/ }).check();
    await patient.getByRole('button', { name: 'Go to the waiting room' }).click();
    await expect(patient.getByRole('heading', { name: 'You are in the waiting room' })).toBeVisible();

    await page.getByRole('button', { name: 'Online visits', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Zanele Dube waits for you' })).toBeVisible();
    await looksRight(page, 'now-waits');
    await page.getByRole('button', { name: 'Stop now' }).click();
    await expect(done(page)).toContainText('You are not available now');
});

test('visits paid ahead: sell, buy, use one, and give the rest back', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, phone] = [number(), number()];
    const centre = `Ahead ${owner.slice(4)}`;
    artisan('demo:centre', owner, centre, '--online', '--ahead', `--call=${phone}`);

    // The patient buys at home and pays the centre.
    const patient = await someone(browser);
    await patientIn(patient, phone);
    await patient.goto('/me/visits');
    await patient.getByRole('button', { name: /^Visits paid ahead/ }).click();
    await patient.getByRole('button', { name: 'Look at 5 times Doctor visit for Zanele' }).click();
    await patient.getByRole('button', { name: 'Buy it' }).click();
    await expect(patient.getByText('Read the points and tap that you agree.')).toBeVisible();
    await patient.getByRole('checkbox', { name: 'I have read this' }).check();
    await looksRight(patient, 'ahead-buy');
    await patient.getByRole('button', { name: 'Buy it' }).click();
    await expect(patient.getByRole('heading', { name: 'R2 600 to pay' })).toBeVisible();
    await patient.getByRole('button', { name: 'Pay R2 600' }).click();
    await patient.getByRole('button', { name: 'Play: it is paid' }).click();
    await expect(patient.getByRole('heading', { name: 'Paid. Thank you' })).toBeVisible();
    await patient.goto('/me/packages');
    await expect(patient.getByRole('heading', { name: '5 visits are paid' })).toBeVisible();
    await looksRight(patient, 'ahead-mine');

    // The practice makes a package, sells one, and takes a visit from it.
    await enter(page, owner, centre);
    await menu(page, 'Bills');
    await page.getByRole('button', { name: /^Paid ahead/ }).click();
    await expect(page.getByRole('heading', { name: '1 patient wants money back' })).toBeVisible();
    await looksRight(page, 'ahead');
    await page.getByRole('button', { name: 'New package' }).click();
    await page.getByLabel('Which visit?').selectOption({ label: 'Follow-up visit, R310' });
    await page.getByLabel('How many visits?').selectOption('4');
    await expect(page.getByText('Patients pay R1 240')).toBeVisible();
    await looksRight(page, 'ahead-new');
    await page.getByRole('button', { name: 'Start selling it' }).click();
    await expect(done(page)).toContainText('4 times Follow-up visit can be sold');

    await page.getByRole('button', { name: 'Give the rest back to Nomsa Dlamini' }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'Yes, end it' }).click();
    await expect(page.getByRole('heading', { name: 'Give R2 080 back' }).first()).toBeVisible();
    await looksRight(page, 'ahead-back');
    await page.getByRole('button', { name: 'I have given it back' }).click();
    await expect(page.getByText(/^Choose|^How/).first()).toBeVisible();
    await page.getByRole('button', { name: /^Bank transfer/ }).click();
    await page.getByRole('button', { name: 'I have given it back' }).click();
    await expect(page.getByRole('heading', { name: 'Settled' })).toBeVisible();

    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Sipho Khumalo' }).filter({ visible: true }).click();
    await page.getByRole('button', { name: /^Sell 5 times Doctor visit/ }).click();
    await page.getByRole('button', { name: 'Make the bill' }).click();
    await expect(page.getByText('Read the points to the patient first.')).toBeVisible();
    await page.getByRole('checkbox', { name: 'I have told this to the patient' }).check();
    await looksRight(page, 'ahead-sell');
    await page.getByRole('button', { name: 'Make the bill' }).click();
    await expect(done(page)).toContainText('The bill is ready');

    // Johan has visits left: one that is done needs no bill.
    const visit = execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); echo app(App\\Tenancy\\CentreContext::class)->run($c->id, function () { $p = App\\Patients\\Patient::query()->where('file_number', 3)->sole(); $s = App\\Prices\\Service::query()->where('name', 'Doctor visit')->sole(); $v = App\\Diary\\Visit::query()->where(['patient_id' => $p->id, 'service_id' => $s->id])->whereNotNull('bill_id')->firstOrFail()->replicate(); $v->fill(['bill_id' => null, 'starts_at' => now()->subDays(70), 'ends_at' => now()->subDays(70)->addMinutes(15), 'key' => (string) str()->uuid()])->save(); return $v->id; });`]).toString().trim();
    await page.goto(`/centre/visits/${visit}`);
    await looksRight(page, 'ahead-visit');
    await page.getByRole('button', { name: 'Take it from the package' }).click();
    await expect(done(page)).toContainText('Taken from the package');
    await expect(page.getByText('2 left. No bill is needed.', { exact: false })).toBeVisible();
    await page.getByRole('button', { name: 'That was wrong' }).click();
    await page.getByLabel('Why?').fill('Wrong visit');
    await page.getByRole('button', { name: 'Put it back' }).click();
    await expect(done(page)).toContainText('Put back into the package');

    await patient.getByRole('button', { name: 'I want the rest back of 5 times Doctor visit' }).click();
    await patient.getByRole('button', { name: 'Yes, ask for it' }).click();
    await expect(done(patient)).toContainText('The centre knows');
    await looksRight(patient, 'ahead-asked');
});
