import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { fits } from './checks';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

test('a care team measures, corrects and treats', async ({ page }) => {
    test.setTimeout(240_000);
    const phone = number();
    const centre = `Care ${number().slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', phone, centre]);
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();

    // From the queue to the values.
    await menu(page, 'Queue');
    await page.getByRole('button', { name: 'Open the visit of Ayesha Patel' }).click();
    await page.getByRole('button', { name: 'Vitals and treatment' }).click();
    await expect(page.getByText('Not measured here yet')).toBeVisible();
    await page.getByRole('button', { name: 'Measure', exact: true }).click();
    await page.getByLabel('Temperature').fill('3,6');
    await page.getByLabel('Blood pressure, upper').fill('118');
    await page.getByRole('button', { name: 'Save and sign' }).click();
    await expect(page.getByText('Check this. It must be between 25 and 45.')).toBeVisible();
    await expect(page.getByText('Blood pressure has two numbers.')).toBeVisible();
    await page.getByLabel('Temperature').fill('38,6');
    await page.getByLabel('Blood pressure, lower').fill('76');
    await page.getByLabel(/^Pulse/).fill('104');
    await page.getByRole('button', { name: 'Awake', exact: true }).click();
    await page.getByRole('button', { name: 'No', exact: true }).click();
    await looksRight(page, 'care-measure');
    await page.getByRole('button', { name: 'Save and sign' }).click();
    await expect(done(page)).toContainText('Saved');
    await page.getByRole('button', { name: 'How urgent?' }).click();
    await page.getByRole('button', { name: /^Soon/ }).click();
    await page.getByLabel('Why?').fill('High fever');
    await page.getByRole('button', { name: 'Change the queue' }).click();
    await expect(done(page)).toContainText('The queue is changed');

    await page.getByRole('button', { name: 'Treatment', exact: true }).click();
    await page.getByLabel('What was done?').selectOption({ label: 'Injection' });
    await page.getByLabel('More about it').fill('Left arm');
    await page.getByLabel('Item 1', { exact: true }).fill('Syringe 2 ml');
    await page.getByLabel('Batch of item 1').fill('B771');
    await looksRight(page, 'care-treatment');
    await page.getByRole('button', { name: 'Save and sign' }).click();
    await expect(done(page)).toContainText('Written down');
    await expect(page.getByText('Injection: Left arm')).toBeVisible();

    // Sipho has values of the last months.
    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Sipho Khumalo' }).filter({ visible: true }).click();
    await page.getByRole('button', { name: 'Vitals and treatment' }).click();
    await expect(page.getByRole('img', { name: /^Blood pressure over time/ })).toBeVisible();
    await page.getByRole('button', { name: 'Measure', exact: true }).click();
    await page.getByLabel('Blood pressure, upper').fill('136');
    await page.getByLabel('Blood pressure, lower').fill('84');
    await page.getByLabel(/^Pulse/).fill('134');
    await page.getByLabel(/^Weight/).fill('57,6');
    await page.getByRole('button', { name: 'Save and sign' }).click();
    await expect(page.getByText(/it was 87\.6 kg\. Is 57\.6 kg right\?/)).toBeVisible();
    await page.getByLabel(/^Weight/).fill('87,2');
    await page.getByRole('button', { name: 'Save and sign' }).click();
    await expect(done(page)).toContainText('Saved');
    await page.getByRole('button', { name: /^Correct the measurement/ }).first().click();
    await page.getByLabel(/^Pulse/).fill('84');
    await page.getByLabel('What was wrong?').fill('Wrong key');
    await page.getByRole('button', { name: 'Save the correction' }).click();
    await expect(done(page)).toContainText('Corrected');
    await expect(page.getByText('Corrected: Wrong key')).toBeVisible();
    await looksRight(page, 'care');
    await page.getByRole('button', { name: 'Weight', exact: true }).click();
    await page.getByRole('button', { name: 'Weight: show table' }).click();
    await fits(page);
    await page.getByRole('button', { name: 'Larger text' }).click();
    await fits(page);
});

/** One switch for the whole system, so it is turned in one place only. The look of the page is checked on every size. */
test('signs come only after HQ wrote down the yes of a doctor', async ({ page: hq, browser }) => {
    test.setTimeout(150_000);
    const hqPhone = number();
    execFileSync('php', ['artisan', 'hq:add', hqPhone, 'Lindiwe Maseko']);
    await signIn(hq, hqPhone);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(hq);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await hq.goto('/hq/settings/levels');
    const alone = test.info().project.name === 'computer';
    if (alone) await expect(hq.getByRole('heading', { name: 'Draft. The levels are off' })).toBeVisible();
    await looksRight(hq, 'hq-levels');
    if (!alone) return;

    // First somebody who is not a doctor tries them out.
    await hq.getByLabel('Who tests?').fill('Thabo');
    await hq.getByRole('button', { name: 'Turn on for a test' }).click();
    await expect(hq.getByRole('heading', { name: 'On for a test' })).toBeVisible();
    await looksRight(hq, 'hq-levels-test');
    await hq.getByLabel('Why?').fill('Now a doctor');
    await hq.getByRole('button', { name: 'Turn the levels off' }).click();
    await expect(done(hq)).toContainText('The levels are off');

    // The doctor is made up.
    await hq.getByLabel('Name of the doctor').fill('Dr Made Up');
    await hq.getByLabel('HPCSA number').fill('MP0123456');
    await hq.getByLabel(/^Where is the signed paper/).fill('Made up for a test, 4 January 2027');
    await hq.getByLabel(/^The doctor has seen/).check();
    await hq.getByRole('button', { name: 'Turn the levels on' }).click();
    await expect(done(hq)).toContainText('The levels are on');

    const page = await someone(browser);
    const phone = number();
    const centre = `Signs ${number().slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', phone, centre]);
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Patients');
    await page.getByRole('button', { name: 'Open the file of Sipho Khumalo' }).filter({ visible: true }).click();
    await page.getByRole('button', { name: 'Vitals and treatment' }).click();
    await page.getByRole('button', { name: 'Measure', exact: true }).click();
    await page.getByLabel(/^Pulse/).fill('134');
    await page.getByLabel('Oxygen').fill('95');
    await page.getByRole('button', { name: 'Save and sign' }).click();
    await expect(page.getByText('Signs are a help, not a diagnosis.')).toBeVisible();
    await expect(page.getByRole('alert').filter({ hasText: 'Pulse 134 a minute' })).toBeVisible();
    await expect(page.getByText('Far outside. Tell a doctor now', { exact: true })).toBeVisible();
    await looksRight(page, 'care-signs');

    await hq.getByLabel('Why?').fill('End of the test');
    await hq.getByRole('button', { name: 'Turn the levels off' }).click();
    await expect(done(hq)).toContainText('The levels are off');
    await page.reload();
    await expect(page.getByText('A doctor has not approved the levels yet.')).toBeVisible();
});
