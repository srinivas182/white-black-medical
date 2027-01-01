import { expect, test } from '@playwright/test';
import { birth, done, Guide, inDays, menu, press } from './guide';

test('5. a test, from the order to the answer', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 5, title: 'Laboratory and pictures', goal: 'Results that cannot wait are called, two people check each result, and the patient reads simple words.',
        people: [['Patient (Nomsa Zwane)', '70'], ['Owner of the laboratory, also a doctor', '30'], ['Lab technologist', '32'], ['Pathologist', '33'], ['Radiographer', '34'], ['Radiologist', '35'], ['Quality lead', '36']],
        say: 'A result that cannot wait never lies in a list. Two people look at each result, and the report about a picture warns when left and right do not fit.',
        ask: ['How does a doctor hear about a dangerous result today?', 'How many results do you correct in a month?'],
    });
    const lab = await g.fresh('lab');
    const tech = await g.as('32', lab);
    await g.step(tech, { who: 'Lab technologist', title: 'A result that cannot wait', do: ['Open **Laboratory**. On top it says that a result needs a call now.', 'Tap **Call now**, type whom you spoke to, and tap **Told**.'], see: 'The page asks for one thing more: let the person **say patient and value back to you**. Tick it and tap **Told** again.' }, async () => {
        await menu(tech, 'Laboratory');
        await press(tech, 'Call now');
        await tech.getByLabel('Who did you speak to?').fill('Dr Naledi Mokoena');
        await press(tech, 'Told');
        await expect(tech.getByText('Let the person say patient and value back to you')).toBeVisible();
        await tech.getByLabel('The person said patient and value back to me').check();
        await press(tech, 'Told');
        await expect(done(tech)).toContainText('Written down');
    });
    await g.step(tech, { who: 'Lab technologist', title: 'A machine that is wrong', do: ['Go back to **Laboratory**, then **Machines and checks**.', 'Tap **Check Chemistry analyser**, type low **3.6** and high **6.1**. Tap **Save the check**.', 'Write what you do about it, and save again.'], see: '**The machine is closed.** Nobody can type results of it until a good check.' }, async () => {
        await menu(tech, 'Laboratory');
        await press(tech, 'Machines and checks');
        await press(tech, 'Check Chemistry analyser');
        await tech.getByRole('textbox', { name: /^Low control/ }).fill('3.6');
        await tech.getByRole('textbox', { name: /^High control/ }).fill('6.1');
        await press(tech, 'Save the check');
        await expect(tech.getByText('It is outside the limits.', { exact: false })).toBeVisible();
        await tech.getByLabel(/^What do you do about it/).fill('New control opened, measured again');
        await press(tech, 'Save the check');
        await expect(tech.getByText('The machine is closed').first()).toBeVisible();
    });
    await g.step(tech, { who: 'Lab technologist', title: 'The machine is right again', do: ['Tap **Check Chemistry analyser** again, type low **3.0** and high **6.0**. Save.'], see: '**The machine is right.** Results can be typed.' }, async () => {
        await press(tech, 'Check Chemistry analyser');
        await tech.getByRole('textbox', { name: /^Low control/ }).fill('3.0');
        await tech.getByRole('textbox', { name: /^High control/ }).fill('6.0');
        await press(tech, 'Save the check');
        await expect(done(tech)).toContainText('The machine is right');
    });
    await g.step(tech, { who: 'Lab technologist', title: 'Confirm what a machine sent', do: ['Open **Laboratory**, then **Sent by machines**.', 'At **Sugar of Zodwa Sibiya** the machine put a sign. Look, tick **I looked at the machine and the tube**, tap **Confirm**.'], see: '**Confirmed.** Nobody types the number, so nobody types it wrong.' }, async () => {
        await menu(tech, 'Laboratory');
        await press(tech, 'Sent by machines');
        await tech.getByRole('listitem').filter({ has: tech.getByRole('button', { name: 'Confirm Sugar of Zodwa Sibiya' }) }).getByRole('checkbox').first().check();
        await press(tech, 'Confirm Sugar of Zodwa Sibiya');
        await expect(done(tech)).toContainText('Confirmed');
    });
    await g.step(tech, { who: 'Lab technologist', title: 'Type a result, with a mistake', do: ['Open **Laboratory**, **To test**, and **Kidney and salts of Andries Fourie**.', 'Type potassium **42**, sodium **139**, creatinine **96**. Tap **Give it to a second person**.'], see: '**This is hardly possible.** A point is missing: it should be 4.2.' }, async () => {
        await menu(tech, 'Laboratory');
        await press(tech, /^To test/);
        await press(tech, 'Open Kidney and salts of Andries Fourie');
        await tech.getByLabel(/^Potassium/).fill('42');
        await tech.getByLabel(/^Sodium/).fill('139');
        await tech.getByLabel(/^Creatinine/).fill('96');
        await press(tech, 'Give it to a second person');
        await expect(tech.getByText('This is hardly possible.', { exact: false }).first()).toBeVisible();
    });
    await g.step(tech, { who: 'Lab technologist', title: 'Nobody checks the own work', do: ['Type **4.2** and tap **Give it to a second person**.', 'Open **Laboratory** again and the same result under **To check**.'], see: '**Waits for a second person.** You have no button to release it.' }, async () => {
        await tech.getByLabel(/^Potassium/).fill('4.2');
        await press(tech, 'Give it to a second person');
        await expect(done(tech)).toContainText(/Typed|Confirmed/);
        await menu(tech, 'Laboratory');
        await press(tech, /^To check/);
        await press(tech, 'Open Kidney and salts of Andries Fourie');
        await expect(tech.getByRole('heading', { name: 'Waits for a second person' })).toBeVisible();
        await expect(tech.getByRole('button', { name: 'Release it' })).toHaveCount(0);
    });
    const second = await g.as('33', lab);
    await g.step(second, { who: 'Pathologist', title: 'Look twice, then sign', do: ['Open **Laboratory**, **To check** and the same result.', 'Read the note: the machine sent other numbers than those that were typed.', 'Tap **Sign it** at once. Then compare, tick the box, and tap it again.'], see: 'Without the tick nothing happens. Then the result is **released** and the doctor can read it.' }, async () => {
        await menu(second, 'Laboratory');
        await press(second, /^To check/);
        await press(second, 'Open Kidney and salts of Andries Fourie');
        await expect(second.getByText('The machine sent something else. Look at it before you release.')).toBeVisible();
        await press(second, 'Sign it');
        await expect(second.getByText(/then tick the box/)).toBeVisible();
        await second.getByLabel('Name, tube and values are the same as on the machine').check();
        await press(second, 'Sign it');
        await expect(done(second)).toContainText(/Released|Signed/);
    });
    const doctor = await g.as('30', lab);
    await g.step(doctor, { who: 'Doctor', title: 'Read it and tell the patient', do: ['Open **Tests** and tap **Read Kidney and salts of Andries Fourie**.', 'Tap **I have read it**. Choose how it looks and what comes next, and write in simple words what it means.', 'Tap **Show it to the patient**.'], see: '**The patient can see it.**' }, async () => {
        await menu(doctor, 'Tests');
        await press(doctor, 'Read Kidney and salts of Andries Fourie');
        await press(doctor, 'I have read it');
        await expect(done(doctor)).toContainText('off your list');
        await doctor.getByLabel(/^What does it mean/).fill('Your kidneys work a little slower than usual. Drink enough water. We test it again in 3 months.');
        await doctor.getByRole('button', { name: /^A little different, and that is fine/ }).click();
        await press(doctor, 'Do what your doctor writes here');
        await press(doctor, 'Show it to the patient');
        await expect(done(doctor)).toContainText('The patient can see it');
    });

    const radio = await g.as('34', lab);
    await g.step(radio, { who: 'Radiographer', title: 'Give a time for an X-ray', do: ['Open **Imaging**. Tap **Give a time: Sizwe Mokoena, Chest**.', 'Choose a time and tap **Give this time**.'], see: '**It has a time.**' }, async () => {
        await menu(radio, 'Imaging');
        await press(radio, 'Give a time: Sizwe Mokoena, Chest');
        const free = radio.getByLabel(/^Time on/);
        for (let i = 0; i < 4 && (await free.locator('option').count()) < 2; i++) { await press(radio, 'Look at the next day'); await radio.waitForLoadState('networkidle'); }
        await free.selectOption({ index: 1 });
        await press(radio, 'Give this time');
        await expect(done(radio)).toContainText('It has a time');
    });
    await g.step(radio, { who: 'Radiographer', title: 'The right person, the right part', do: ['Open **Sizwe Mokoena, Chest** at the time that you gave, and tap **Yes, is here**.', 'Ask the birth date: **8 March 2001**. Tap **Said name and birth date**, tick the part, answer the questions with **No**.', 'Tap **Nothing speaks against it**.'], see: '**May go in.** If you skip one question, the page says which one.' }, async () => {
        const all = radio.getByRole('button', { name: /^Open Sizwe Mokoena, Chest/ });
        const here = radio.getByRole('button', { name: 'Yes, is here' });
        await expect(all.first()).toBeVisible();
        // An older picture of the same person can stand in the list too.
        for (let i = 0, n = await all.count(); i < n; i++) {
            await all.nth(i).click();
            await radio.waitForURL(/orders/);
            await expect(radio.getByRole('heading', { name: /^Sizwe Mokoena/ })).toBeVisible();
            if (await here.isVisible()) break;
            await menu(radio, 'Imaging');
        }
        await press(radio, 'Yes, is here');
        await expect(done(radio)).toContainText('Is here');
        await press(radio, 'Nothing speaks against it');
        await expect(radio.getByText('Type the birth date that the patient says.')).toBeVisible();
        await radio.getByLabel('Birth date that the patient says').fill('2001-03-08');
        await press(radio, 'Said name and birth date');
        await radio.getByLabel(/The patient said which part/).check();
        await radio.getByRole('button', { name: /last weeks.*: No$/ }).click();
        await press(radio, 'Nothing speaks against it');
        await expect(done(radio)).toContainText('May go in');
    });
    await g.step(radio, { who: 'Radiographer', title: 'Write down the dose', do: ['Type **2** pictures and the dose **11,2**. Tap **The picture is made**.', 'Choose any picture file at **File of the picture**.'], see: '**The picture is here.** The dose stands in the register of radiation.' }, async () => {
        await radio.getByLabel(/How many pictures, all of them/).fill('2');
        await radio.getByLabel(/Dose times area/).fill('11,2');
        await press(radio, 'The picture is made');
        await expect(done(radio)).toContainText('Written down');
        await radio.getByLabel('File of the picture').setInputFiles('resources/demo/sunrise.png');
        await expect(done(radio)).toContainText('The picture is here');
    });
    await g.step(doctor, { who: 'Doctor', title: 'Stop an X-ray', do: ['Open **Imaging** and **Karabo Maseko**. She may be pregnant.', 'Tap **Do not make it**, write why, tap **Save the decision**.'], see: '**No picture is made.** You can order an ultrasound instead.' }, async () => {
        await menu(doctor, 'Imaging');
        await press(doctor, 'Open Karabo Maseko');
        await expect(doctor.getByRole('heading', { name: 'A doctor decides' })).toBeVisible();
        await press(doctor, 'Do not make it');
        await doctor.getByLabel('Why?').fill('First a test, and ultrasound');
        await press(doctor, 'Save the decision');
        await expect(done(doctor)).toContainText('No picture is made');
    });
    const reader = await g.as('35', lab);
    await g.step(reader, { who: 'Radiologist', title: 'Call about an urgent picture', do: ['Open **Imaging**, then **Read pictures**.', 'Open the finding that is not confirmed. Tap **I called a doctor**, type the name, tap **Knows it now**.'], see: '**Could not wait. Confirmed.**' }, async () => {
        await menu(reader, 'Imaging');
        await press(reader, 'Read pictures');
        await press(reader, 'Open Karabo Maseko');
        await press(reader, 'I called a doctor');
        await reader.getByLabel(/^Whom did you call/).fill('Dr Naledi Mokoena');
        await press(reader, 'Knows it now');
        await expect(done(reader)).toContainText('Written down');
    });
    await g.step(reader, { who: 'Radiologist', title: 'Compare with the old picture', do: ['Go back to **Read pictures** and tap **Read Andries Botha, Knee, left**.', 'Tap **Larger**.'], see: 'The new and the old picture side by side, with the old report. It says **Only to look at, not for a diagnosis.**' }, async () => {
        await menu(reader, 'Imaging');
        await press(reader, 'Read pictures');
        await press(reader, 'Read Andries Botha, Knee, left');
        await expect(reader.getByAltText('Now: Knee, left')).toBeVisible();
        await expect(reader.getByAltText(/^Before: Knee, left/)).toBeVisible();
    });
    await g.step(reader, { who: 'Radiologist', title: 'Speak or type, and get a draft', do: ['Tap **Speak, and get a draft**, then **Type it quickly**.', 'Type: **The right knee has some fluid in the joint. There is no break.** Tap **Write the draft**.', 'Take the draft over.'], see: 'The computer sorts your words into a report. It is only a draft: **check it.**' }, async () => {
        await press(reader, 'Speak, and get a draft');
        await reader.getByRole('button', { name: /^Type it quickly/ }).click();
        await reader.getByLabel(/^What do you see/).fill('The right knee has some fluid in the joint. There is no break. In conclusion, fluid after a fall, and nothing is broken.');
        await press(reader, 'Write the draft');
        await expect(reader.getByRole('heading', { name: 'Check the draft' })).toBeVisible({ timeout: 30_000 });
        await reader.getByRole('region', { name: 'Draft by the computer' }).getByRole('button', { name: /^(Use|Take|Put)/ }).click();
        await expect(reader.getByRole('textbox', { name: 'What was seen' })).toHaveValue(/right knee/);
    });
    await g.step(reader, { who: 'Radiologist', title: 'Left is not right', do: ['Choose **It can wait** and **In a licensed viewer**. Tap **Sign the report**.'], see: '**The order says left, your words only say right.** The report is not signed.' }, async () => {
        await reader.getByRole('button', { name: /^It can wait/ }).click();
        await press(reader, 'In a licensed viewer');
        await press(reader, 'Sign the report');
        await expect(reader.getByText('The order says left, your words only say right.')).toBeVisible();
    });
    await g.step(reader, { who: 'Radiologist', title: 'Sign the right words', do: ['Change **right** to **left**. Tick the old picture that you compared.', 'Tap **Sign the report**.'], see: '**Signed.**' }, async () => {
        await reader.getByRole('textbox', { name: 'What was seen' }).fill('The left knee has some fluid in the joint. There is no break.');
        await reader.getByRole('checkbox', { name: /^Knee, left/ }).first().check();
        await press(reader, 'Sign the report');
        await expect(done(reader)).toContainText('Signed');
    });
    const lead = await g.as('36', lab);
    await g.step(lead, { who: 'Quality lead', title: 'Repair a mistake for good', do: ['Open **Lab quality**, **Refused tubes**, and tap **Repair** at one tube.', 'Write what has to become better and until when. Tap **Open the repair**.'], see: 'The repair has a person and a day. Whoever did it cannot close it: **a second person looks.**' }, async () => {
        await menu(lead, 'Lab quality');
        await press(lead, /^Refused tubes/);
        await lead.getByRole('button', { name: /^Repair: tube/ }).first().click();
        await lead.getByLabel(/^What has to become better/).fill('Every tube has its label');
        await lead.getByLabel('Until').fill(inDays(7));
        await press(lead, 'Open the repair');
        await expect(lead.getByRole('heading', { name: 'Every tube has its label' })).toBeVisible();
    });
    const nomsa = await g.as('70', undefined, true);
    await nomsa.goto('/me');
    await birth(nomsa, '1987-08-03');
    await g.step(nomsa, { who: 'Patient', title: 'Read my result', do: ['Sign in on a phone as Nomsa Zwane, birth date **3 August 1987**.', 'At **New results** tap **Open**, and open the newest one.'], see: 'Your result in plain words: **As it should be**, why it was measured, and when to test again.' }, async () => {
        await nomsa.getByRole('region', { name: 'New results' }).getByRole('button', { name: 'Open' }).click();
        await nomsa.waitForURL((u) => u.pathname !== '/me');
        await press(nomsa, /^Sugar As it should be/);
        await expect(nomsa.getByRole('heading', { name: /Sugar/ }).first()).toBeVisible();
    });
    g.end();
});
