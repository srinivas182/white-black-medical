import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { fits } from './checks';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const openBooking = async (page: Page, patient: string) => {
    await menu(page, 'Patients');
    await page.getByRole('button', { name: `Open the file of ${patient}` }).filter({ visible: true }).click();
    await page.getByRole('button', { name: 'Book a visit' }).click();
    await expect(page.getByRole('heading', { name: patient })).toBeVisible();
};
const firstTime = (page: Page) => page.getByRole('group', { name: 'Free times' }).getByRole('button').first();

test('plan the hours, book, move, cancel and give the time to who waits', async ({ page }) => {
    test.setTimeout(150_000);
    const phone = number();
    execFileSync('php', ['artisan', 'demo:centre', phone]);
    await signIn(page, phone);
    await page.getByRole('button', { name: /Sunrise/ }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: /Sunrise/ }).click();

    await menu(page, 'Diary');
    await expect(page.getByRole('heading', { name: 'Today' })).toBeVisible();
    await looksRight(page, 'diary');
    await page.getByRole('button', { name: 'Week', exact: true }).click();
    await looksRight(page, 'diary-week');
    await page.getByRole('button', { name: 'Hours and rooms' }).click();
    await expect(page.getByRole('heading', { name: /have working hours/ })).toBeVisible();
    await looksRight(page, 'diary-plan');
    await page.getByRole('button', { name: /^Change hours of/ }).first().click();
    await page.getByLabel('From', { exact: true }).first().fill('09:00');
    await page.getByRole('button', { name: 'Same times for all days' }).click();
    await expect(page.getByLabel('From', { exact: true }).nth(4)).toHaveValue('09:00');
    await looksRight(page, 'diary-hours');
    await page.getByRole('button', { name: 'Save the hours' }).click();
    await expect(done(page)).toBeVisible();
    await page.getByLabel('New room').fill('Room 3');
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Take off Room 3' })).toBeVisible();

    await openBooking(page, 'Nomsa Dlamini');
    await page.getByRole('button', { name: /^Doctor visit/ }).click();
    await page.getByRole('button', { name: 'Later days' }).click();
    await firstTime(page).click();
    await page.getByLabel('Why does the patient come?').fill('Cough for a week');
    await page.getByLabel('Room').selectOption({ label: 'Room 3' });
    await looksRight(page, 'diary-book');
    await page.getByRole('button', { name: 'Book this visit' }).click();
    await expect(done(page)).toContainText('Booked for');
    await expect(page.getByText('Cough for a week')).toBeVisible();
    await looksRight(page, 'diary-visit');
    await page.getByRole('button', { name: 'Larger text' }).click();
    await fits(page);
    await page.getByRole('button', { name: 'Larger text' }).click();

    await page.getByRole('button', { name: 'Move', exact: true }).click();
    await expect(page.getByLabel('Why does the patient come?')).toHaveValue('Cough for a week');
    await firstTime(page).click();
    await page.getByRole('button', { name: 'Move the visit' }).click();
    await expect(page.getByRole('alert').filter({ hasText: 'Type why the visit is moved.' })).toBeVisible();
    await firstTime(page).click();
    await page.getByLabel('Why is it moved?').fill('Patient asked');
    await page.getByRole('button', { name: 'Move the visit' }).click();
    await expect(done(page)).toContainText('Moved');

    const visit = page.url();
    await openBooking(page, 'Kagiso Molefe');
    await page.getByRole('button', { name: /^Doctor visit/ }).click();
    await page.getByRole('button', { name: 'Waiting list' }).click();
    await page.getByRole('button', { name: 'Put on the waiting list' }).click();
    await expect(done(page)).toBeVisible();
    await menu(page, 'Diary');
    await page.getByRole('button', { name: 'Waiting list' }).click();
    await expect(page.getByText('Kagiso Molefe').filter({ visible: true })).toBeVisible();
    await looksRight(page, 'diary-waiting');

    await page.goto(visit);
    await page.getByRole('button', { name: 'Cancel the visit' }).click();
    await page.getByLabel('Reason').fill('Feels better');
    await page.getByRole('button', { name: 'Yes, cancel the visit' }).click();
    await expect(page.getByRole('heading', { name: 'Who could take this time?' })).toBeVisible();
    await looksRight(page, 'diary-cancelled');
    await page.getByRole('button', { name: 'Book Kagiso Molefe' }).click();
    await firstTime(page).click();
    await page.getByRole('button', { name: 'Book this visit' }).click();
    await expect(done(page)).toContainText('Booked for');
});
