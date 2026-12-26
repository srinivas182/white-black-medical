import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { appCode, done, looksRight, menu, number, signIn } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

/** Signs in and gives back the key of the authenticator: the extra lock asks for it again. */
async function enter(page: Page, phone: string, centre: string) {
    execFileSync('php', ['artisan', 'demo:centre', phone, centre, '--people=']);
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    const secret = await page.getByTestId('secret').innerText();
    await page.getByLabel('Code from the app').fill(appCode(secret));
    await press(page, 'Turn on the second step');
    await press(page, 'I have saved them');
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    return secret;
}

test('a counsellor opens the extra lock, writes, shares a safety plan, and locks again', async ({ page }) => {
    test.setTimeout(180_000);
    const owner = number();
    const secret = await enter(page, owner, `Talk ${owner.slice(4)}`);
    await menu(page, 'Private talks');
    await expect(page.getByRole('heading', { name: '1 person waits for your call' })).toBeVisible();
    await looksRight(page, 'counsel-board');
    await press(page, 'Open Palesa Mokoena');
    await expect(page.getByRole('heading', { name: 'Private file of Palesa Mokoena' })).toBeVisible();
    await looksRight(page, 'counsel-lock');
    await page.getByLabel('Code from the app').fill('000000');
    await press(page, 'Open the lock');
    await expect(page.getByRole('alert').filter({ hasText: 'The code is not right' })).toBeVisible();
    // The code of the sign-in was used. The next one comes within 30 seconds.
    await expect(async () => {
        await page.getByLabel('Code from the app').fill(appCode(secret));
        await press(page, 'Open the lock');
        await expect(page.getByRole('heading', { name: 'Notes', exact: true })).toBeVisible({ timeout: 4000 });
    }).toPass({ timeout: 60_000, intervals: [8000] });
    await looksRight(page, 'counsel-file');

    await press(page, 'Write down a talk');
    await press(page, 'Save behind the lock');
    await expect(page.getByRole('alert').filter({ hasText: 'Write what the talk was about' })).toBeVisible();
    await page.getByLabel('What we talked about').fill('She slept two nights well.');
    await press(page, 'Save behind the lock');
    await expect(page.getByRole('alert').filter({ hasText: 'There is a safety plan' })).toBeVisible();
    await page.getByLabel(/^Next contact/).fill(new Date(Date.now() + 2 * 86_400_000).toISOString().slice(0, 10));
    await press(page, 'Save behind the lock');
    await expect(done(page)).toContainText('Written down');
    await press(page, 'Write a new version');
    await page.getByLabel(/When do you talk again/).fill(new Date(Date.now() + 2 * 86_400_000).toISOString().slice(0, 10));
    await looksRight(page, 'counsel-safety');
    await press(page, 'Save the safety plan');
    await expect(done(page)).toContainText('The safety plan is saved');
    await press(page, 'Lock it now');
    await expect(done(page)).toContainText('Locked');
    await press(page, 'Open Palesa Mokoena');
    await expect(page.getByLabel('Code from the app')).toBeVisible();
});

test('a midwife writes down a birth, sees a sign of danger, and somebody answers', async ({ page }) => {
    test.setTimeout(180_000);
    const owner = number();
    await enter(page, owner, `Birth ${owner.slice(4)}`);
    await menu(page, 'Mothers');
    await expect(page.getByRole('heading', { name: '1 family needs you now' })).toBeVisible();
    await looksRight(page, 'births-board');
    await press(page, 'Open Nandi Zulu');
    await expect(page.getByRole('heading', { name: 'Lwazi: a doctor has to look today' })).toBeVisible();
    await looksRight(page, 'birth-file');
    await press(page, 'Something is done');
    await page.getByLabel(/What was done/).fill('Dr van Wyk has him now');
    await press(page, 'Take it off the list');
    await expect(done(page)).toContainText('Written down');
    await press(page, 'Look at Nandi, Day 3 to 6');
    await press(page, 'Write it down');
    await expect(page.getByRole('alert').filter({ hasText: 'Say something to each line' })).toBeVisible();
    for (const b of await page.getByRole('button', { name: /: Fine$/ }).all()) await b.click();
    await looksRight(page, 'birth-look');
    await press(page, 'Write it down');
    await expect(done(page)).toContainText('Written down');

    // Quiet words when a baby has died.
    await menu(page, 'Mothers');
    await press(page, 'Open Anna Smit');
    await expect(page.getByRole('heading', { name: 'What can help the parents' })).toBeVisible();
    await looksRight(page, 'birth-loss');

    // A birth from the file of the mother.
    await menu(page, 'Patients');
    await page.getByLabel(/Name/).first().fill('Lerato');
    await press(page, 'Find');
    await page.getByRole('button', { name: /^Open.*Lerato/ }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: /^Bab|^Birth/ }).first().click();
    if (await page.getByRole('heading', { name: 'The birth' }).count() && await page.getByLabel('Weeks of the pregnancy').count()) {
        await looksRight(page, 'birth-new');
        await press(page, 'Write it down');
        await expect(page.getByRole('alert').filter({ hasText: 'Choose where' })).toBeVisible();
    }
});

test('a nurse plans a home visit and answers one that needs the clinic', async ({ page }) => {
    test.setTimeout(150_000);
    const owner = number();
    await enter(page, owner, `Round ${owner.slice(4)}`);
    await menu(page, 'Home visits');
    await expect(page.getByRole('heading', { name: '1 home needs the clinic' })).toBeVisible();
    await looksRight(page, 'rounds-board');
    await page.getByRole('button', { name: /^Answer for/ }).first().click();
    await page.getByLabel(/What happens now/).fill('New tablets are ready, Sizwe brings them');
    await press(page, 'Save the answer');
    await expect(done(page)).toContainText('Written down');
    await menu(page, 'Patients');
    await page.getByLabel(/Name/).first().fill('Botha');
    await press(page, 'Find');
    await page.getByRole('button', { name: /^Open.*Johan Botha/ }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: /^Home visit/ }).filter({ hasText: 'None planned' }).click();
    await press(page, 'Plan the visit');
    await expect(page.getByRole('alert').filter({ hasText: 'Choose who goes' })).toBeVisible();
    await press(page, 'Sizwe Mthembu');
    await page.getByLabel(/How to find the home/).fill('9 Mofolo Street, green roof');
    await page.getByLabel(/Why does somebody go/).fill('He fell last week');
    await page.getByLabel('Look if the home is safe: falls, water, food').check();
    await page.getByLabel(/The patient knows/).check();
    await looksRight(page, 'round-new');
    await press(page, 'Plan the visit');
    await expect(done(page)).toContainText('The visit is planned');
});
