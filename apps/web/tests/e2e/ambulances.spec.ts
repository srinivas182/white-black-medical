import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { looksRight, done, number, setUpSecondStep, signIn, someone } from './people';

async function come(page: Page, phone: string, place: string | RegExp) {
    await signIn(page, phone);
    await page.getByRole('button', { name: place }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: place }).click();
}

test('a centre asks, the control room sends the nearest team, the crew drives, and the page about the patient closes', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const [owner, room, crew] = [number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--ambulances=${room}`, `--ambulance-crew=${crew}`]);

    await come(page, owner, new RegExp(centre));
    await page.goto('/centre/ambulances');
    await expect(page.getByRole('heading', { name: '2 requests wait for a yes' })).toBeVisible();
    await looksRight(page, 'ambulance-board');
    await page.getByRole('button', { name: 'Ask for an ambulance' }).click();
    await page.getByLabel(/^Area or town where the patient goes/).fill('Johannesburg');
    await page.getByLabel(/^Where does the patient go/).fill('Big Demo Hospital, 100 Example Road, emergency door');
    await page.getByRole('button', { name: /^Advanced life support/ }).click();
    await page.getByRole('checkbox', { name: 'Oxygen' }).click();
    await page.getByRole('textbox', { name: /^Patient/ }).fill('Thabiso Khoza');
    await page.getByLabel(/^What does the crew have to know/).fill('Made-up example: fell from a ladder, his leg hurts.');
    await page.getByRole('button', { name: 'Send the request' }).click();
    await expect(page.getByText('Read this, and tick it.')).toBeVisible();
    await looksRight(page, 'ambulance-ask');
    await page.getByRole('checkbox', { name: /^Nobody is in danger now/ }).click();
    await page.getByRole('button', { name: 'Send the request' }).click();
    await expect(done(page)).toContainText('The request has gone out');

    // The control room sees what is needed, and not who it is.
    const desk = await someone(browser);
    await come(desk, room, /Your ambulance service/);
    await expect(desk.getByRole('heading', { name: '3 requests wait for you' })).toBeVisible();
    await expect(desk.getByText('Thabiso')).toBeHidden();
    await expect(desk.getByText('100 Example Road, emergency door')).toBeHidden();
    await looksRight(desk, 'ambulance-room');
    await desk.getByRole('button', { name: /^Answer number 18/ }).click();
    await expect(desk.getByText('You read who it is after your yes')).toBeVisible();
    await desk.getByLabel(/^In how many minutes/).fill('14');
    await looksRight(desk, 'ambulance-answer');
    await desk.getByRole('button', { name: 'Yes, we come' }).click();
    await expect(done(desk)).toContainText('It is yours');
    await expect(desk.getByRole('heading', { name: 'Thabiso Khoza' })).toBeVisible();

    // The crew, on a phone.
    const car = await someone(browser);
    await come(car, crew, /Your ambulance service/);
    await expect(car.getByRole('heading', { name: 'One trip for your team' })).toBeVisible();
    await car.getByRole('button', { name: /^Open number 18/ }).click();
    await car.getByRole('button', { name: 'We are on the way' }).click();
    await expect(car.getByRole('button', { name: 'We are at the door' })).toBeVisible();
    await looksRight(car, 'ambulance-crew');
    await page.reload();
    await expect(page.getByRole('heading', { name: 'On the way' })).toBeVisible();
    await looksRight(page, 'ambulance-follow');
    for (const step of ['We are at the door', 'We leave with the patient', 'We have arrived']) await car.getByRole('button', { name: step }).click();
    await car.getByLabel(/^Who has taken over/).fill('Dr Made Up');
    await car.getByLabel(/^Work/).fill('Doctor');
    await car.getByRole('button', { name: 'Handed over' }).click();
    await expect(done(car)).toContainText('is closed now');
    await car.getByRole('button', { name: /^Open number 18/ }).click();
    await expect(car.getByText('nothing about the patient stands here any more')).toBeVisible();
    await expect(car.getByText('Thabiso')).toBeHidden();

    await desk.goto('/ambulance/teams');
    await expect(desk.getByRole('heading', { name: 'Team 2' })).toBeVisible();
    await looksRight(desk, 'ambulance-teams');
    await page.goto('/centre/ambulances/services');
    await expect(page.getByRole('heading', { name: 'Demo Rescue' })).toBeVisible();
    await page.getByRole('button', { name: 'Let a service in' }).click();
    await looksRight(page, 'ambulance-services');
});
