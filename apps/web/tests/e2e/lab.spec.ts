import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

test('a sample goes from the order to the laboratory, one is refused, and it is taken again', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Lab ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--tests=']);
    await signIn(page, owner);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(page, 'Tests');
    await expect(page.getByRole('heading', { name: '2 samples need you' })).toBeVisible();
    await looksRight(page, 'lab-board');

    // The list comes from the handbook of the laboratory.
    await press(page, 'Laboratories and tests');
    await press(page, 'Add a test');
    await press(page, 'Save the test');
    await expect(page.getByText('Compare it with the handbook, then tick the box.')).toBeVisible();
    await press(page, 'Vaal Laboratory');
    await page.getByRole('textbox', { name: /^Test, as it stands/ }).fill('Thyroid');
    await press(page, 'Gold or yellow tube');
    await press(page, 'In the cool box');
    await page.getByRole('textbox', { name: /^At the laboratory within/ }).fill('48');
    await page.getByLabel('I have compared this with the handbook').check();
    await looksRight(page, 'lab-setup');
    await press(page, 'Save the test');
    await expect(done(page)).toContainText('Saved');

    // An order. The same test again asks first.
    await menu(page, 'Patients');
    await page.getByLabel(/Name/).first().fill('Mahlangu');
    await press(page, 'Find');
    await page.getByRole('button', { name: /^Open.*Karabo Mahlangu|^Open Karabo/ }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: /^Tests/ }).filter({ hasText: 'to take' }).click();
    await press(page, 'Kidney test');
    await press(page, 'Thyroid');
    await expect(page.getByText('1 tube:')).toBeVisible();
    await page.getByRole('textbox', { name: /^Why/ }).fill('Always tired, cold hands');
    await press(page, 'Order');
    await expect(page.getByText('Name and sample go to another company.', { exact: false })).toBeVisible();
    await press(page, 'The patient');
    await press(page, 'Order');
    await expect(page.getByText(/Kidney test was ordered on .* already/)).toBeVisible();
    await looksRight(page, 'lab-order');
    await press(page, 'Kidney test');
    await press(page, 'Order');
    await expect(done(page)).toContainText('is written down');

    // First the person. The page does not help with the birth date.
    await press(page, 'Take the samples');
    await expect(page.getByText('1984')).toHaveCount(0);
    await page.getByLabel('The patient said: Karabo Mahlangu').check();
    await page.getByLabel('Birth date that the patient says').fill('1984-02-12');
    await press(page, 'Said both without help');
    await press(page, 'Check and make the labels');
    await expect(page.getByRole('alert').filter({ hasText: 'This is not the birth date in the file' })).toBeVisible();
    await looksRight(page, 'lab-who');
    await page.getByLabel('Birth date that the patient says').fill('1984-02-11');
    // One tube is left for another day.
    await page.getByRole('checkbox', { name: /Thyroid/ }).uncheck();
    await press(page, 'Check and make the labels');
    await expect(done(page)).toContainText('It is the right person');
    await looksRight(page, 'lab-take');
    await press(page, 'Print the labels');
    const labels = page.getByRole('region', { name: /^Label for/ });
    await expect(labels).toHaveCount(2);
    await expect(labels.first()).toContainText('Karabo Mahlangu');
    await expect(labels.first()).not.toContainText('blood count');
    await looksRight(page, 'lab-labels');
    const codes = Object.fromEntries(await labels.evaluateAll((all) => all.map((l) => [l.getAttribute('aria-label')!.replace('Label for ', ''), /[2-9A-Z]{5}-[2-9A-Z]{5}/.exec(l.textContent ?? '')![0]])));
    await press(page, 'Back to the tubes');
    const tube = (name: string) => page.getByRole('listitem').filter({ hasText: name }).filter({ has: page.getByRole('button', { name: 'It is taken' }) });
    // The labels are swapped.
    await tube('Purple tube').getByLabel(/^Label on the tube/).fill(codes['Gold or yellow tube']!);
    await tube('Purple tube').getByRole('button', { name: 'It is taken' }).click();
    await expect(page.getByText('This label belongs to another tube of this patient. Look at the colour.')).toBeVisible();
    await looksRight(page, 'lab-wrong-label');
    await tube('Purple tube').getByLabel(/^Label on the tube/).fill(codes['Purple tube']!);
    await tube('Purple tube').getByRole('button', { name: 'It is taken' }).click();
    await expect(done(page)).toContainText('Taken');
    await tube('Gold or yellow tube').getByLabel(/^Label on the tube/).fill(codes['Gold or yellow tube']!.slice(-4));
    await tube('Gold or yellow tube').getByRole('button', { name: 'It is taken' }).click();
    await expect(tube('Gold or yellow tube')).toHaveCount(0);

    // One bag, and the laboratory answers without an account.
    await menu(page, 'Tests');
    await press(page, 'Pack a bag for Vaal Laboratory, in the cool box');
    await page.getByLabel('Who takes it along?').fill('Sipho of the courier');
    await press(page, 'It goes now');
    await expect(done(page)).toContainText('The bag is on its way');
    await looksRight(page, 'lab-bag');
    const code = await page.getByText(/^[2-9A-Z]{5}-[2-9A-Z]{5}$/).first().innerText();
    await press(page, 'Paper for the bag');
    await expect(page.getByText('Always tired', { exact: false })).toHaveCount(0);
    await expect(page.getByText('Tired for some weeks', { exact: false }).first()).toBeVisible();
    await looksRight(page, 'lab-paper');

    const lab = await someone(browser);
    await lab.goto(`/lab/${code.replace('-', '')}`);
    await looksRight(lab, 'lab-door');
    await press(lab, 'Open the bag');
    await expect(lab.getByRole('heading', { name: '2 tubes to look at' })).toBeVisible();
    await lab.getByLabel('Your name').fill('Nomsa Dube');
    await press(lab, 'Refuse: Karabo Mahlangu');
    await press(lab, 'Too little in it');
    await looksRight(lab, 'lab-answer');
    await press(lab, 'Refuse it');
    await expect(done(lab)).toContainText('Refused');
    await lab.getByLabel(/^Count the tubes/).fill('2');
    await press(lab, 'All received');
    await expect(lab.getByText('You count 2, and there should be 1.', { exact: false })).toBeVisible();
    await lab.getByLabel(/^Count the tubes/).fill('1');
    await press(lab, 'All received');
    await expect(lab.getByRole('heading', { name: 'All done. Thank you' })).toBeVisible();
    await lab.close();

    // The centre knows it at once, and takes it again.
    await menu(page, 'Tests').catch(() => page.goto('/centre/tests'));
    await expect(page.getByRole('heading', { name: '3 samples need you' })).toBeVisible();
    await press(page, /^Open Karabo Mahlangu, Cholesterol/);
    await expect(page.getByText('Too little in it.', { exact: false }).first()).toBeVisible();
    await looksRight(page, 'lab-sample');
    await press(page, 'Take it again');
    await expect(done(page)).toContainText('It is on the list again');
    await press(page, 'Open the first tube');
    await expect(page.getByText('It is taken again')).toBeVisible();
});
