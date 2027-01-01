import { expect, test } from '@playwright/test';
import { done, Guide, menu, no, number, opened, press } from './guide';

test('3. the team comes in', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 3, title: 'The team comes in', goal: 'Each person gets an own sign-in, sees only the own work, and can practise first.',
        people: [['Owner of the new hospital', 'the phone number from story 1'], ['New nurse', 'any other phone number, for example 082 555 0093'], ['New doctor', 'for example 082 555 0094'], ['New front desk', 'for example 082 555 0095']],
        say: 'Each person signs in with the own phone number. You see who did what, and when somebody leaves, the access ends at once.',
        ask: ['How long does it take today until a new nurse can work in your system?', 'Who may see money, and who may not?'],
    });
    const { name, end } = await opened(g, 'Hospital');
    const ends = [1, 2, 3].map((n) => String(84 + ((Number(end) - 84 + n) % 16)));
    const who = 'Owner of the new hospital';
    const me = await g.as(end, name);
    const invite = async (person: string, phone: string, search: string, role: string) => {
        if (!me.url().endsWith('/centre/team')) await menu(me, 'Team');
        await press(me, 'Invite someone');
        await me.getByLabel('Name').fill(person);
        await me.getByLabel('Phone number').fill(phone);
        await me.locator('input').and(me.getByLabel('Roles')).first().fill(search);
        await press(me, role);
        await press(me, 'Invite');
    };
    await g.step(me, { who, title: 'Invite a nurse', do: ['Open **Team** and tap **Invite someone**.', 'Type name and phone number. Search the role **Nurse** and tap it.', 'Tap **Invite**.'], see: '**Thandi Radebe can sign in now.** The invitation works for 7 days.', also: ['Type a wrong phone number first, for example 12: the page shows how a number looks.'] }, async () => {
        await invite('Thandi Radebe', '12', 'nurse', 'Nurse');
        await no(me, 'Check the number');
        await me.getByLabel('Phone number').fill(number(ends[0]!));
        await press(me, 'Invite');
        await expect(done(me)).toContainText('Thandi Radebe can sign in now');
    });
    await g.step(me, { who, title: 'Invite a doctor and the front desk', do: ['Do the same for a doctor with the role **Doctor**, and for a person with the role **Receptionist**.'], see: 'Three people stand in the list as **Invited**, with the day when it ends.' }, async () => {
        await invite('Dr Sipho Maseko', number(ends[1]!), 'doctor', 'Doctor and solo GP');
        await expect(done(me)).toContainText('Dr Sipho Maseko can sign in now');
        await invite('Lebo Mthethwa', number(ends[2]!), 'reception', 'Receptionist');
        await expect(done(me)).toContainText('Lebo Mthethwa can sign in now');
    });
    const nurse = await g.as(ends[0]!, name);
    await g.step(nurse, { who: 'New nurse', title: 'Come in as a nurse', do: ['Sign in with the phone number of the nurse and open the hospital.', 'Look at the menu.'], see: '**Patients** is there. **Team, Income and Settings are not:** they belong to others.' }, async () => {
        await expect(nurse.getByRole('heading', { name: /^Good to see you, Thandi/ })).toBeVisible();
        await expect(nurse.getByRole('navigation', { name: 'Main menu' }).getByRole('button', { name: 'Patients' })).toBeVisible();
        for (const closed of ['Team', 'Income', 'Settings']) await expect(nurse.getByRole('navigation', { name: 'Main menu' }).getByRole('button', { name: closed, exact: true })).toHaveCount(0);
    });
    await g.step(nurse, { who: 'New nurse', title: 'Try a closed page', do: ['Type **/centre/income** behind the address of the site.'], see: 'The page does not open. A hidden menu is not the only lock.' }, async () => {
        const answer = await nurse.goto('/centre/income');
        expect(answer?.status()).toBeGreaterThanOrEqual(400);
    });
    await nurse.goto('/centre');
    await g.step(nurse, { who: 'New nurse', title: 'Practise with made-up patients', do: ['Open **Practice** and tap **Go and practise**.'], see: 'A striped bar on each page: **Practice. Nobody here is real.** Nothing is sent.' }, async () => {
        await menu(nurse, 'Practice');
        await press(nurse, 'Go and practise');
        await expect(done(nurse)).toContainText('You practise now');
        await expect(nurse.getByRole('region', { name: 'Practice' })).toBeVisible();
    });
    await g.step(nurse, { who: 'New nurse', title: 'Leave practice', do: ['Tap **Leave practice**.'], see: '**Back at your centre.** The bar is gone.' }, async () => {
        await press(nurse, 'Leave practice');
        await expect(done(nurse)).toContainText('Back at your centre');
        await expect(nurse.getByRole('region', { name: 'Practice' })).toHaveCount(0);
    });
    await g.step(nurse, { who: 'New nurse', title: 'Ask for help', do: ['Tap **Ask me** at the bottom.', 'Type **holiday** or another word.'], see: 'Answers in simple words. What is missing can be sent to HQ.' }, async () => {
        await press(nurse, 'Ask me');
        await expect(nurse.getByRole('dialog').filter({ visible: true }).first()).toBeVisible();
    });
    const doctor = await g.as(ends[1]!, name);
    await g.step(doctor, { who: 'New doctor', title: 'Come in as a doctor', do: ['Sign in with the phone number of the doctor and open the hospital.'], see: '**My day** of a doctor: patients, diary and results.' }, async () => {
        await expect(doctor.getByRole('heading', { name: /^Good to see you/ })).toBeVisible();
    });
    const desk = await g.as(ends[2]!, name);
    await g.step(desk, { who: 'New front desk', title: 'Come in as the front desk', do: ['Sign in with the phone number of the front desk.', 'Open **Patients**.'], see: 'The front desk can add patients and book, but reads no notes of doctors.' }, async () => {
        await menu(desk, 'Patients');
    });
    await g.step(me, { who, title: 'See who came in', do: ['Open **Team** again.'], see: 'The three people stand as **Working** now.' }, async () => {
        await menu(me, 'Team');
        await me.reload();
        await expect(me.getByText('Lebo Mthethwa').filter({ visible: true }).first()).toBeVisible();
    });
    await g.step(me, { who, title: 'Stop the access of one person', do: ['At the nurse tap **Stop access**, then **Yes, stop**.', 'In the browser of the nurse tap any menu.'], see: '**Access is stopped.** The nurse is out at the next tap, on each device.', also: ['**Let back in** opens it again with the same roles.'] }, async () => {
        await me.getByRole('button', { name: 'Stop access of Thandi Radebe' }).filter({ visible: true }).click();
        await press(me, 'Yes, stop');
        await expect(done(me)).toContainText('Access of Thandi Radebe is stopped');
        await nurse.goto('/centre');
        await expect(nurse).not.toHaveURL(/\/centre/);
        await me.getByRole('button', { name: /^Let Thandi Radebe back in/ }).filter({ visible: true }).click();
        await expect(done(me)).toBeVisible();
    });
    await g.step(me, { who, title: 'Who did what', do: ['Open **Activity**.'], see: 'Each step stands there with name and time. Nobody can change this list.' }, async () => {
        await menu(me, 'Activity');
        await expect(me.getByText('invited Thandi Radebe as Nurse')).toBeVisible();
    });
    g.end();
});
