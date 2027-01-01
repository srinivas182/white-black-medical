import { expect, test } from '@playwright/test';
import { birth, done, findFile, Guide, menu, no, press } from './guide';

test('4. one patient, one day', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 4, title: 'One patient, one day', goal: 'From booking at home to a paid bill, across six people.',
        people: [['New patient (Nomsa Dlamini)', 'any phone number that is not in the list, for example 082 555 0096'], ['Front desk', '13'], ['Nurse', '22'], ['Owner who is also a doctor', '02'], ['Pharmacy', 'no sign-in']],
        say: 'The patient books at home, the front desk sees who waits, the doctor writes once, and the bill is paid with one tap. Nobody types the same thing twice.',
        ask: ['How do your patients book today?', 'Where do you lose the most time between the door and the bill?'],
    });
    const centre = await g.fresh('centre');
    const home = await g.as(String(84 + (Math.floor(Date.now() / 60_000) % 16)), undefined, true);
    await home.goto('/me');
    await g.step(home, { who: 'Patient', title: 'Say who you are', do: ['Sign in with a new phone number. Use a phone, or make the window small. Tap **Use a code** if the number has no password.', 'Type **Nomsa**, **Dlamini** and the birth date **9 June 1984**. Tap **Save this person**.'], see: '**Nomsa is added.** More people of the family can be added with the same phone.' }, async () => {
        const first = home.getByLabel('First name');
        const box = home.getByLabel('Your birth date');
        await expect(first.or(box).or(home.getByRole('navigation', { name: 'Main menu' })).first()).toBeVisible();
        // The number was used in an earlier run.
        if (!(await first.isVisible())) { await birth(home, '1984-06-09'); return; }
        await first.fill('Nomsa');
        await home.getByLabel('Last name').fill('Dlamini');
        await home.getByLabel('Birth date').fill('1984-06-09');
        await press(home, 'Save this person');
        await expect(done(home)).toContainText('Nomsa is added');
    });
    await g.step(home, { who: 'Patient', title: 'Book a visit', do: ['Tap **Book a visit**, type **Sunrise** and tap **Find**.', 'Choose the newest centre, then **Doctor visit**, a day and a time.', 'The first time a centre asks a few things: **No ID now**, **Female**, **We pay ourselves**, **Yes, send**. Tap **Book this visit**.'], see: '**Your visit is booked.**' }, async () => {
        await home.goto(`/me/book?find=${encodeURIComponent(centre)}`);
        await home.getByRole('button', { name: `Book at ${centre}` }).first().click();
        const whom = home.getByRole('group', { name: 'Who is it for?' }).getByRole('button', { name: 'Nomsa Dlamini' });
        await expect(home.getByRole('button', { name: /^Doctor visit/ }).first()).toBeVisible();
        if (await whom.count()) await whom.first().click();
        await home.getByRole('button', { name: /^Doctor visit/ }).first().click();
        await home.getByRole('button', { name: /, \d+ free$/ }).nth(2).click();
        await home.getByRole('group', { name: 'Free times' }).getByRole('button').nth(3).click();
        for (const answer of ['No ID now', 'Female', 'We pay ourselves', 'Yes, send']) await press(home, answer);
        await press(home, 'Book this visit');
        await expect(done(home)).toContainText('Your visit is booked');
    });
    await g.step(home, { who: 'Patient', title: 'Tell about an allergy', do: ['On the page of the visit type **Penicillin** at **Is there anything you must not get?**', 'Tap **Give this to the doctor**.'], see: '**The doctor can read it now.**' }, async () => {
        await home.getByLabel('Is there anything you must not get?').fill('Penicillin');
        await press(home, 'Give this to the doctor');
        await expect(done(home)).toContainText('The doctor can read it now');
    });
    await g.step(home, { who: 'Patient', title: 'Move the visit', do: ['Tap **Move**, choose another day and time, tap **Move my visit**.'], see: '**Your visit is moved.** The old time is free for others.' }, async () => {
        await press(home, 'Move');
        await home.getByRole('button', { name: /, \d+ free$/ }).nth(3).click();
        await expect(home.getByRole('button', { name: /, \d+ free$/ }).nth(3)).toHaveAttribute('aria-pressed', 'true');
        await home.getByRole('group', { name: 'Free times' }).getByRole('button').nth(5).click();
        await press(home, 'Move my visit');
        await expect(done(home)).toContainText('Your visit is moved');
    });

    const desk = await g.as('13', centre);
    await g.step(desk, { who: 'Front desk', title: 'Register somebody who walks in', do: ['Open **Patients**, tap **Register a patient**.', 'Type the ID number **7503305044098** and the rest, tap **Register**.', 'Then type the right number **7503305044089**.'], see: 'The wrong ID number is found: **typing mistake**. With the right one birth date and sex are filled in by themselves.', also: ['Register the same person again without an ID: **Is this the same person?** Tap **Yes, open this file**.'] }, async () => {
        await menu(desk, 'Patients');
        await press(desk, 'Register a patient');
        await desk.getByLabel('ID number').fill('7503305044098');
        await desk.getByLabel('First name').fill('Sizwe');
        await desk.getByLabel('Last name').fill('Mthembu');
        await desk.getByLabel('Birth date').fill('1975-03-30');
        await press(desk, 'Male');
        await press(desk, /^The patient/);
        await press(desk, 'Register');
        await no(desk, 'typing mistake');
        await desk.getByLabel('ID number').fill('7503305044089');
        await expect(desk.getByText('Birth date and sex are filled in')).toBeVisible();
        await press(desk, 'Register');
        await expect(done(desk)).toContainText('Sizwe Mthembu is registered');
        await menu(desk, 'Patients');
        await press(desk, 'Register a patient');
        await desk.getByLabel('First name').fill('Sizwe');
        await desk.getByLabel('Last name').fill('Mthembu');
        await desk.getByLabel('Birth date').fill('1975-03-30');
        await press(desk, 'Male');
        await press(desk, 'No ID now');
        await press(desk, /^The patient/);
        await press(desk, 'Register');
        await expect(desk.getByText('Is this the same person?').first()).toBeVisible();
        await press(desk, 'Yes, open the file of Sizwe Mthembu');
    });
    await g.step(desk, { who: 'Front desk', title: 'Give a number, and say who cannot wait', do: ['On the file tap **Is here now**, then **Help now**.', 'Write a reason and tap **Give a number**.'], see: '**Sizwe needs help now** and stands first in the queue.', also: ['Leave the reason empty: the page asks for it.'] }, async () => {
        await press(desk, 'Is here now');
        await press(desk, /^Help now/);
        await press(desk, 'Give a number');
        await expect(desk.getByText('Type in a few words why this person cannot wait.')).toBeVisible();
        await desk.getByLabel('Why?').fill('Strong pain in the chest');
        await press(desk, 'Give a number');
        await expect(done(desk)).toContainText('Number');
        await expect(desk.getByText(/needs help now/).first()).toBeVisible();
    });
    const tv = await g.page();
    await g.step(tv, { who: 'Front desk', title: 'Connect the television of the waiting room', do: ['Open **blackandwhitemedical.com/screen** in a second window.', 'At the front desk open **Queue**, type the letters of the screen and tap **Connect the screen**.'], see: 'The screen shows your centre and the next numbers. No names.' }, async () => {
        await tv.goto('/screen');
        const code = await tv.getByTestId('screen-code').innerText();
        if (!desk.url().includes('/centre/queue')) await menu(desk, 'Queue');
        await desk.getByLabel('Letters on the screen').fill(code);
        await press(desk, 'Connect the screen');
        await expect(done(desk)).toContainText('The screen is connected');
        await expect(tv.getByTestId('screen-code')).toHaveCount(0, { timeout: 20_000 });
    });
    await g.step(desk, { who: 'Front desk', title: 'Call the patient in', do: ['Tap **Call number** at the first person.'], see: 'The television shows the number and the room within seconds.' }, async () => {
        await desk.getByRole('button', { name: /^Call number \d+$/ }).first().click();
        await expect(desk.getByRole('button', { name: /^Visit of .* is done$/ }).first()).toBeVisible();
        await expect(tv.getByText('Sizwe')).toHaveCount(0);
    });
    await g.step(desk, { who: 'Front desk', title: 'Check who booked online', do: ['Open **Patients**. At Nomsa Dlamini it says **Check who this is**. Open that file.', 'Look at the ID card of the person, then tap **Same person as file**, then **Yes, one file**.'], see: '**Both files are one now.** Before this check no doctor can write into the new file.' }, async () => {
        await menu(desk, 'Patients');
        await desk.getByRole('button', { name: 'Open the file of Nomsa Dlamini' }).filter({ visible: true }).first().click();
        await expect(desk.getByRole('heading', { name: 'Who is this?' })).toBeVisible();
        await desk.getByRole('button', { name: /^Same person as file/ }).first().click();
        await press(desk, 'Yes, one file');
        await expect(done(desk)).toContainText('Both files are one now');
    });
    let key = '';
    await g.step(desk, { who: 'Front desk', title: 'Open the file for the patient', do: ['On the same file tap **Show in the app of the patient**.', 'Give the code to the patient. Only to the person who stands in front of you.'], see: 'A code that works once.', look: desk.getByTestId('app-code') }, async () => {
        await press(desk, 'Show in the app of the patient');
        key = await desk.getByTestId('app-code').innerText();
    });
    await g.step(home, { who: 'Patient', title: 'Connect the file', do: ['Open **Visits** and tap **I have a code from my centre**.', 'Type the code and tap **Connect the file**.'], see: 'The centre **is connected.** Results and prescriptions of this centre come to the phone now.' }, async () => {
        await menu(home, 'Visits');
        await press(home, 'I have a code from my centre');
        const whose = home.getByLabel('Whose file is it?');
        if (await whose.count()) await whose.selectOption({ label: 'Nomsa Dlamini' });
        await home.getByLabel('Code', { exact: true }).fill(key);
        await press(home, 'Connect the file');
        await expect(done(home)).toContainText('is connected');
    });

    const nurse = await g.as('22', centre);
    await g.step(nurse, { who: 'Nurse', title: 'Measure, with a mistake', do: ['Open **Queue** and tap Sizwe Mthembu under **Rooms now**, then **Vitals and treatment**, **Measure**.', 'Type temperature **3,6** and only the upper blood pressure **118**. Tap **Save and sign**.'], see: 'Nothing is saved. The page says that 3,6 cannot be right and that blood pressure has two numbers.' }, async () => {
        await menu(nurse, 'Queue');
        await nurse.getByRole('button', { name: /Sizwe Mthembu/ }).first().click();
        await press(nurse, 'Vitals and treatment');
        await press(nurse, 'Measure');
        await nurse.getByLabel('Temperature').fill('3,6');
        await nurse.getByLabel('Blood pressure, upper').fill('118');
        await press(nurse, 'Save and sign');
        await expect(nurse.getByText('Blood pressure has two numbers.')).toBeVisible();
    });
    await g.step(nurse, { who: 'Nurse', title: 'Measure right, and treat', do: ['Type **38,6**, lower pressure **76**, pulse **104**, tap **Awake**, then **Save and sign**.', 'Tap **Treatment**, choose **Injection**, write **Left arm** and save.'], see: 'Both stand in the file with your name and the time.' }, async () => {
        await nurse.getByLabel('Temperature').fill('38,6');
        await nurse.getByLabel('Blood pressure, lower').fill('76');
        await nurse.getByLabel(/^Pulse/).fill('104');
        await press(nurse, 'Awake');
        await press(nurse, 'Save and sign');
        await expect(done(nurse)).toContainText('Saved');
        await press(nurse, 'Treatment');
        await nurse.getByLabel('What was done?').selectOption({ label: 'Injection' });
        await nurse.getByLabel('More about it').fill('Left arm');
        await press(nurse, 'Save and sign');
        await expect(done(nurse)).toContainText('Written down');
    });

    const doctor = await g.as('02', centre);
    const file = () => findFile(doctor, 'Nomsa Dlamini');
    await g.step(doctor, { who: 'Doctor', title: 'Write the note and sign', do: ['Open **Patients**, type **Nomsa**, tap **Find** and open her file. Then **Story and notes**, **Write a note**.', 'Fill in why she came, what you found, what you think it is, and simple words for her.', 'Tap **Sign the note**.'], see: '**Signed.** From now on nobody can change it without a trace.', also: ['Close the page before you sign: the draft is still there.'] }, async () => {
        await file();
        await press(doctor, /^Story and notes/);
        const write = doctor.getByRole('button', { name: 'Write a note' });
        await expect(write.or(doctor.getByLabel('Why the person came')).first()).toBeVisible();
        if (await write.isVisible()) await write.click();
        await doctor.getByLabel('Why the person came').fill('Cough for five days');
        await doctor.getByLabel('What I found').fill('Chest is clear.');
        await doctor.getByLabel('What I think it is').fill('Common cold');
        await doctor.getByLabel('For the patient, in simple words').fill('Drink a lot. Come back if you get a fever.');
        await expect(doctor.getByText(/^Kept as a draft/)).toBeVisible();
        await menu(doctor, 'My day');
        await file();
        await press(doctor, /^Story and notes/);
        const on = doctor.getByRole('button', { name: /^(Write a note|Go on with the note|Go on writing)$/ });
        await expect(on.or(doctor.getByLabel('Why the person came')).first()).toBeVisible();
        if (await on.first().isVisible()) await on.first().click();
        await expect(doctor.getByLabel('Why the person came')).toHaveValue('Cough for five days');
        await press(doctor, 'Sign the note');
        await expect(done(doctor)).toContainText('Signed');
    });
    await g.step(doctor, { who: 'Doctor', title: 'Correct a signed note', do: ['Tap **Correct the note**, change **Common cold** to **Flu**.', 'Write what was wrong and tap **Sign the new version**.'], see: 'The new version stands on top. **Show the old version** still shows the first one.' }, async () => {
        await doctor.getByRole('button', { name: /^Correct the note of/ }).first().click();
        await doctor.getByLabel('What I think it is').fill('Flu');
        await press(doctor, 'Sign the new version');
        await expect(doctor.getByText('Say what was wrong. It stands next to the old version.')).toBeVisible();
        await doctor.getByLabel('What was wrong?').fill('The test was positive');
        await press(doctor, 'Sign the new version');
        await expect(done(doctor)).toContainText('Corrected and signed');
    });
    const medicine = async (n: number, name: string, strength: string) => {
        const box = doctor.getByRole('group', { name: `Medicine ${n}`, exact: true });
        await box.getByLabel('Name on the box').fill(name);
        await box.getByLabel('Strength').fill(strength);
        await box.getByLabel('What is it?').selectOption('tablet');
        await box.getByLabel(/^How many each time/).fill('28');
        await box.getByLabel('How to take it').fill('1 in the morning');
        await box.getByLabel('Schedule on the box').selectOption('3');
        await box.getByLabel('Repeats after the first time').selectOption('1');
    };
    await g.step(doctor, { who: 'Doctor', title: 'Your numbers as a doctor', do: ['Tap **Prescription**, then **My numbers**.', 'Type **MBChB**, **MP 0123456** and the test account **demo** at the signature service. Save.'], see: '**Saved.** These numbers stand on each prescription. You type them once.' }, async () => {
        await press(doctor, 'Prescription');
        await press(doctor, 'My numbers');
        await doctor.getByLabel('Qualification').fill('MBChB');
        await doctor.getByLabel('Number at the HPCSA').fill('MP 0123456');
        await doctor.getByLabel(/^Account at the signature service/).fill('demo');
        await press(doctor, 'Save my numbers');
        await expect(done(doctor)).toContainText('Saved');
    });
    await g.step(doctor, { who: 'Doctor', title: 'Two medicines that do not fit', do: ['Write **Exampril**, 20 mg, 28 tablets, schedule 3.', 'Tap **Another medicine** and write **Samplofen**, 200 mg.', 'At allergies write **Penicillin, exampril?** Choose **Electronically**.'], see: 'Two warnings. **Sign** is grey until you take one out or give a reason. The medicines are invented.' }, async () => {
        await medicine(1, 'Exampril', '20 mg');
        await press(doctor, 'Another medicine');
        await medicine(2, 'Samplofen', '200 mg');
        await doctor.getByLabel('Allergies').fill('Penicillin, exampril?');
        await expect(doctor.getByText('Exampril and Samplofen do not go together')).toBeVisible();
        await press(doctor, /^Electronically/);
        await expect(doctor.getByRole('button', { name: 'Sign the prescription' })).toBeDisabled();
    });
    await g.step(doctor, { who: 'Doctor', title: 'Sign the prescription', do: ['Take out medicine 2 and write why Exampril is right.', 'Type the home address and the PIN **1234** of the test signature.', 'Tap **Sign the prescription**.'], see: '**Signed. The patient has the code.**', also: ['Type the PIN 0000: **Nothing is signed.**'] }, async () => {
        await press(doctor, 'Take out medicine 2');
        await expect(doctor.getByText('Exampril and Samplofen do not go together')).toHaveCount(0);
        await doctor.getByLabel(/^Why is it right/).fill('A cough years ago, no allergy');
        await doctor.getByLabel('Home address of the patient').fill('7 Mandela Road, Soweto');
        await doctor.getByLabel(/^Your PIN/).fill('0000');
        await press(doctor, 'Sign the prescription');
        await no(doctor, 'Nothing is signed');
        await doctor.getByLabel(/^Your PIN/).fill('1234');
        await press(doctor, 'Sign the prescription');
        await expect(doctor.getByRole('heading', { name: 'Signed. The patient has the code' })).toBeVisible();
    });
    let code = '';
    await g.step(home, { who: 'Patient', title: 'Show the code of the medicine', do: ['Open **Passport**, then **My prescriptions**.', 'Tap **Show the code** at Exampril.'], see: 'A code of ten signs for the pharmacy. Write it down.' }, async () => {
        await home.goto('/me');
        await menu(home, 'Passport');
        await press(home, 'My prescriptions');
        await home.getByRole('button', { name: /^Show the code: Exampril/ }).first().click();
        code = await home.getByText(/^[A-Z2-9]{5}-[A-Z2-9]{5}$/).first().innerText();
    });
    const shop = await g.page();
    await g.step(shop, { who: 'Pharmacy', title: 'Open the prescription', do: ['Open **blackandwhitemedical.com/rx** without signing in.', 'Type the code and the birth date **9 June 1984**. Tap **Open it**.'], see: 'The medicine, the doctor and the reason for the warning. Because the signature is a test, it says **Practice only. Give nothing.**', also: ['Type a wrong birth date: the code and the date **do not fit together**.'] }, async () => {
        await shop.goto('/rx');
        await shop.getByLabel('Code').fill(code);
        await shop.getByLabel('Birth date of the patient').fill('1984-06-10');
        await press(shop, 'Open it');
        await no(shop, 'do not fit together');
        await shop.getByLabel('Birth date of the patient').fill('1984-06-09');
        await press(shop, 'Open it');
        await expect(shop.getByRole('heading', { name: 'Practice only. Give nothing' })).toBeVisible();
    });
    await g.step(shop, { who: 'Pharmacy', title: 'Ask the doctor', do: ['Tap **Write a question**.', 'Type the question, your name, pharmacy and phone number. Tap **Send the question**.'], see: '**Your question is with the doctor.**' }, async () => {
        await press(shop, 'Write a question');
        await shop.getByLabel('Your question').fill('The patient says 10 mg. Is 20 mg right?');
        await shop.getByLabel('Phone for the doctor').fill('011 555 0177');
        for (const [label, words] of [['Pharmacy and town', 'Corner Pharmacy, Soweto'], ['Your name', 'Palesa Mokoena'], ['Your number at the Pharmacy Council', 'P 12345']] as const) { const box = shop.getByLabel(label); if (await box.count()) await box.fill(words); }
        await press(shop, 'Send the question');
        await expect(done(shop)).toContainText('Your question is with the doctor');
    });
    await g.step(doctor, { who: 'Doctor', title: 'Answer the pharmacy', do: ['Open **Prescriptions**. The question stands on top.', 'Type the answer and tap **Send the answer**.'], see: '**Answered.** The pharmacy reads it with the same code.' }, async () => {
        await menu(doctor, 'Prescriptions');
        await doctor.getByLabel('Your answer').first().fill('Yes, 20 mg is right.');
        await press(doctor, 'Send the answer');
        await expect(done(doctor)).toContainText('Answered');
    });
    await g.step(desk, { who: 'Front desk', title: 'Open the drawer and make the bill', do: ['Open **Bills**, **Cash-up**, type **500** and tap **Start my drawer**.', 'Open the file of Kagiso Molefe and tap **Make a bill**, **Add Doctor visit**, **Make the bill**.', 'Tap **Cash**, then **Save the payment**.'], see: '**Paid in full.**', also: ['Tap Save without choosing how the money came in: the page asks for it.'] }, async () => {
        await menu(desk, 'Bills');
        await desk.getByRole('main').getByRole('button', { name: 'Cash-up' }).click();
        await desk.getByLabel('Cash for change').fill('500');
        await press(desk, 'Start my drawer');
        await expect(done(desk)).toContainText('Your drawer is open');
        await findFile(desk, 'Kagiso Molefe');
        await press(desk, 'Make a bill');
        await press(desk, 'Add Doctor visit');
        await press(desk, 'Make the bill');
        await expect(done(desk)).toContainText('is ready');
        await press(desk, 'Save the payment');
        await no(desk, 'Choose how the money came in');
        await press(desk, 'Cash');
        await press(desk, 'Save the payment');
        await expect(desk.getByRole('heading', { name: 'Paid in full' })).toBeVisible();
    });
    await g.step(desk, { who: 'Front desk', title: 'Ask for a discount', do: ['Make another bill for Kagiso Molefe with **Doctor visit**.', 'Type **50** at **Discount** and the reason **Waited two hours**.', 'Tap **Ask for the discount**.'], see: '**Sent for a yes.** The front desk cannot give a large discount alone.' }, async () => {
        await findFile(desk, 'Kagiso Molefe');
        await press(desk, 'Make a bill');
        await press(desk, 'Add Doctor visit');
        await desk.getByLabel('Discount').fill('50');
        await desk.getByLabel('Reason for the discount').fill('Waited two hours');
        await press(desk, 'Ask for the discount');
        await expect(done(desk)).toContainText('sent for a yes');
    });
    await g.step(doctor, { who: 'Owner', title: 'Say yes to the discount', do: ['Open **Bills**.', 'Tap **Yes** at the discount for Kagiso Molefe.'], see: 'The bill is made with the discount.' }, async () => {
        await menu(doctor, 'Bills');
        await press(doctor, 'Yes to the discount for Kagiso Molefe');
        await expect(done(doctor)).toContainText('is made');
    });
    let link = '';
    await g.step(doctor, { who: 'Owner', title: 'Show a code to pay', do: ['Open the bill of Kagiso Molefe.', 'Tap **Show the code to pay**.'], see: 'A picture that the patient scans. The link has no name in it.' }, async () => {
        const show = doctor.getByRole('button', { name: 'Show the code to pay' });
        if (!(await show.isVisible())) await doctor.getByRole('button', { name: /^Open bill/ }).filter({ visible: true }).first().click();
        await show.click();
        link = await doctor.getByTestId('pay-link').innerText();
    });
    const payer = await g.page(true);
    await g.step(payer, { who: 'Patient', title: 'Pay on the phone', do: ['Scan the picture, or open the link.', 'Tap **Pay**, then **Play: the bank refused it**. Try again with **Play: it is paid**.'], see: 'First **Nothing was paid**, then **Paid. Thank you.** No real money moves.' }, async () => {
        await payer.goto(link);
        await payer.getByRole('button', { name: /^Pay R/ }).click();
        await press(payer, 'Play: the bank refused it');
        await expect(payer.getByRole('heading', { name: 'Nothing was paid' })).toBeVisible();
        await payer.getByRole('button', { name: /^Pay R/ }).click();
        await press(payer, 'Play: it is paid');
        await expect(payer.getByRole('heading', { name: 'Paid. Thank you' })).toBeVisible();
    });
    await g.step(desk, { who: 'Front desk', title: 'Count the drawer', do: ['Open **Bills**, **Cash-up**, **Count my drawer**.', 'Count too little on purpose, for example five notes of R200.', 'Write the reason and tap **Send for a yes**.'], see: 'The page says how much is missing. The owner has to say yes.' }, async () => {
        await menu(desk, 'Bills');
        await desk.getByRole('main').getByRole('button', { name: 'Cash-up' }).click();
        await press(desk, 'Count my drawer');
        await desk.getByLabel('R200', { exact: true }).fill('5');
        await press(desk, 'This is my count');
        await expect(desk.getByRole('heading', { name: /too little$/ })).toBeVisible();
        await desk.getByLabel('Reason').fill('Gave wrong change');
        await press(desk, 'Send for a yes');
        await expect(done(desk)).toContainText('Sent for a yes');
    });
    await g.step(doctor, { who: 'Owner', title: 'Say yes to the drawer', do: ['Open **Bills**, **Cash-up** and the drawer of the front desk.', 'Tap **Yes, finish it**.'], see: '**The drawer is finished.** It also stands under **Activity**.' }, async () => {
        await menu(doctor, 'Bills');
        await doctor.getByRole('main').getByRole('button', { name: 'Cash-up' }).click();
        await doctor.getByRole('button', { name: 'Open the drawer of Lebo Mthethwa' }).first().click();
        await press(doctor, 'Yes, finish it');
        await expect(done(doctor)).toContainText('The drawer is finished');
    });
    g.end();
});
