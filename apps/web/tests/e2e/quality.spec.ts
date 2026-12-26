import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name }).click();
async function inside(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await expect(page.getByRole('navigation').first()).toBeVisible();
}

test('a quality lead looks around, gives a task, tells the team and works on infections', async ({ page, browser }) => {
    test.setTimeout(180_000);
    const [owner, lead] = [number(), number()];
    const centre = `Quality ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--quality=${lead}`]);
    await inside(page, lead, centre);
    await page.goto('/centre/quality');
    await expect(page.getByRole('heading', { name: 'More infections than usual' })).toBeVisible();
    await looksRight(page, 'quality');

    // Did the change of last month help?
    await press(page, 'It did not help: A sign at the desk: name and birth date');
    await expect(done(page)).toContainText('Then it needs something else');

    // A round
    await page.getByRole('button', { name: /^Treatment room/ }).click();
    await page.getByLabel('Room or place').fill('Room 4');
    const lines = page.getByRole('group', { name: /./ }).filter({ has: page.getByRole('button', { name: 'Not here' }) });
    await expect(lines).toHaveCount(6);
    for (let i = 0; i < 5; i++) await lines.nth(i).getByRole('button', { name: i === 1 ? 'No' : 'Yes', exact: true }).click();
    await press(page, 'Save the round');
    await expect(page.getByText('Say yes, no or not here.')).toBeVisible();
    await looksRight(page, 'quality-round');
    await lines.nth(5).getByRole('button', { name: 'Not here' }).click();
    await press(page, 'Save the round');
    await expect(done(page)).toContainText('4 of 5 are fine');
    const round = page.getByTestId('round').first();
    await expect(round).toContainText('Room 4');
    await round.getByRole('button', { name: /^Give a task/ }).click();
    await expect(round.getByLabel('What has to change?')).toHaveValue('Room 4: Hand rub stands where care happens');
    await round.getByLabel('Who does it?').selectOption({ label: 'Thandi Radebe' });
    await round.getByRole('button', { name: 'Give the task' }).click();
    await expect(round.getByText('Choose a day from today on.')).toBeVisible();
    await round.getByLabel('Until').fill(new Date(Date.now() + 5 * 86_400_000).toISOString().slice(0, 10));
    await round.getByRole('button', { name: 'Give the task' }).click();
    await expect(done(page)).toContainText('The task is given');

    // A report with a reason that was there before
    await page.goto('/centre/safety');
    await page.getByRole('button', { name: 'Open incident 2' }).filter({ visible: true }).click();
    await expect(page.getByText('For the same reason:')).toBeVisible();
    await press(page, 'Write a lesson');
    await page.getByLabel('Title').fill('Label at the bed');
    await page.getByLabel('What happened, and what do we do now?').fill('Thandi Radebe mixed up a label.');
    await page.getByLabel(/^Nobody can guess/).check();
    await press(page, 'Tell the team');
    await expect(page.getByRole('alert').filter({ hasText: 'Thandi Radebe' })).toBeVisible();
    await page.getByLabel('What happened, and what do we do now?').fill('A label was on the wrong tube. Now we stick it on at the bed.');
    await press(page, 'Tell the team');
    await expect(page.getByText('The team can read: Label at the bed')).toBeVisible();
    await looksRight(page, 'quality-incident');

    // Infections: the lead sees numbers of files, no names
    await page.goto('/centre/infections');
    await expect(page.getByTestId('infection').first()).toContainText('File');
    await looksRight(page, 'infections');
    const report = page.getByTestId('infection').filter({ hasText: 'has to be reported' });
    await report.getByRole('button', { name: /^Report/ }).click();
    await report.getByRole('button', { name: 'Write it down' }).click();
    await expect(report.getByText('Report it on the official page first', { exact: false })).toBeVisible();
    await report.getByLabel('I have reported it there.').check();
    await report.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await press(page, 'Close the warning about Example: wound infection');
    await page.getByLabel('What did you find and do?').fill('All three were in Room 2. The trolley is cleaned after each patient now.');
    await press(page, 'Close it');
    await expect(done(page)).toContainText('Closed');

    // The owner is a doctor too: names, the file, and what stands in it
    const doctor = await someone(browser);
    await inside(doctor, owner, centre);
    await doctor.goto('/centre/infections');
    const ill = doctor.getByTestId('infection').filter({ hasText: 'Keep apart' });
    await ill.getByRole('button', { name: /^File of/ }).click();
    await expect(doctor.getByRole('note')).toContainText('Keep apart from other patients');
    await doctor.getByRole('button', { name: 'Infection', exact: true }).click();
    await expect(doctor.getByRole('heading', { name: 'Put somebody on the list' })).toBeVisible();
    await press(doctor, 'Put on the list');
    await expect(doctor.getByText('Choose which infection.')).toBeVisible();
    await looksRight(doctor, 'infection-add');
    await doctor.goto('/centre/quality');
    await doctor.getByRole('button', { name: 'I have read it: Label at the bed' }).click();
    await expect(done(doctor)).toContainText('Thank you');
    await doctor.close();
});

test('a lead makes a list of clean hands, and counts with the thumb', async ({ page }) => {
    test.setTimeout(120_000);
    const owner = number();
    const centre = `Hands ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--quality=']);
    await inside(page, owner, centre);
    await page.goto('/centre/quality/lists/new');
    await press(page, 'Treatment room');
    await expect(page.getByLabel('Line 1', { exact: true })).toHaveValue('Soap, water and paper towels are there');
    await looksRight(page, 'quality-list');
    await press(page, /^Clean hands/);
    await page.getByLabel('Name').fill('Hands upstairs');
    await press(page, 'Save the list');
    await expect(done(page)).toContainText('Saved');
    await page.getByRole('button', { name: /^Hands upstairs/ }).click();
    await page.getByLabel('Room or place').fill('Upstairs');
    await press(page, 'Before touching a patient: moments, one more');
    await press(page, 'Before touching a patient: moments, one more');
    await press(page, 'Before touching a patient: cleaned, one more');
    await expect(page.getByText('1 of 2 clean, 50%', { exact: false })).toBeVisible();
    await looksRight(page, 'quality-hands');
    await press(page, 'Save the round');
    await expect(page.getByText('1 of 2 are fine')).toBeVisible();
    // Ready for the next place: everything at nothing again.
    await expect(page.getByRole('status', { name: 'Before touching a patient: moments' })).toHaveText('0');
});
