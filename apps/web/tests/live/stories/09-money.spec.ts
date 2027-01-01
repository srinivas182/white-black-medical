import { expect, test, type Page } from '@playwright/test';
import { birth, done, Guide, inDays, menu, press } from './guide';

test('9. every rand', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 9, title: 'Every rand', goal: 'Cash, medical aids, bills of a stay, costs and the month. All money goes to the account of the centre, never through us.',
        people: [['Receptionist', '13'], ['Owner who is also a doctor', '02'], ['Billing and claims', '15'], ['Patient (Nomvula Khoza)', '72'], ['Finance', '16'], ['Doctor with a share', '20'], ['Owner of the hospital', '40'], ['Case manager', '52']],
        say: 'You see each evening what came in, what is missing and why. A claim does not leave with a mistake that the medical aid would send back.',
        ask: ['How many claims come back to you in a month?', 'How long does your month end take?'],
    });
    const centre = await g.fresh('centre');
    const desk = await g.as('13', centre);
    const drawer = async (page: Page) => { await menu(page, 'Bills'); await page.getByRole('main').getByRole('button', { name: 'Cash-up' }).click(); await expect(page.getByText('Last drawers').first()).toBeVisible(); };
    await g.step(desk, { who: 'Receptionist', title: 'Start the drawer', do: ['Open **Bills**, **Cash-up**.', 'Type **500** at **Cash for change** and tap **Start my drawer**.'], see: '**Your drawer is open.** Each person has an own drawer.' }, async () => {
        await drawer(desk);
        await desk.getByLabel('Cash for change').fill('500');
        await press(desk, 'Start my drawer');
        await expect(done(desk)).toContainText('Your drawer is open');
    });
    await g.step(desk, { who: 'Receptionist', title: 'Take cash', do: ['Open **Patients** and the file of any patient. Tap **Make a bill**, **Add Doctor visit**, **Make the bill**.', 'Tap **Cash**, then **Save the payment**.'], see: '**Paid in full.** The receipt can be printed or sent.' }, async () => {
        await menu(desk, 'Patients');
        await desk.getByRole('button', { name: /^Open the file of/ }).filter({ visible: true }).last().click();
        await press(desk, 'Make a bill');
        await press(desk, 'Add Doctor visit');
        await press(desk, 'Make the bill');
        await expect(done(desk)).toContainText('is ready');
        await press(desk, 'Cash');
        await press(desk, 'Save the payment');
        await expect(desk.getByRole('heading', { name: 'Paid in full' })).toBeVisible();
    });
    await g.step(desk, { who: 'Receptionist', title: 'Count, and say why it does not fit', do: ['Open **Bills**, **Cash-up**, **Count my drawer**.', 'Type how many notes of each kind: R200 **4**, R100 **1**, R20 **2**. Tap **This is my count**.', 'It says that money is missing. Write **Gave wrong change**, tap **Send for a yes**.'], see: 'The program shows the difference only after you have counted. **Sent for a yes.**' }, async () => {
        await drawer(desk);
        await press(desk, 'Count my drawer');
        for (const [n, v] of [['R200', '4'], ['R100', '1'], ['R20', '2']] as const) await desk.getByLabel(n, { exact: true }).fill(v);
        await press(desk, 'This is my count');
        await expect(desk.getByRole('heading', { name: /too little|too much/ })).toBeVisible();
        await desk.getByLabel('Reason').fill('Gave wrong change');
        await press(desk, 'Send for a yes');
        await expect(done(desk)).toContainText('Sent for a yes');
    });
    const owner = await g.as('02', centre);
    await g.step(owner, { who: 'Owner', title: 'Say yes to the drawer', do: ['Open **Bills**, **Cash-up**, and the drawer of the receptionist.', 'Read the reason and tap **Yes, finish it**.'], see: '**The drawer is finished.** It stands in **Activity**, with the name and the time.' }, async () => {
        await drawer(owner);
        await owner.getByRole('button', { name: /^Open the drawer of Lebo/ }).first().click();
        await expect(owner.getByText('Gave wrong change').first()).toBeVisible();
        await press(owner, 'Yes, finish it');
        await expect(done(owner)).toContainText('The drawer is finished');
    });

    const claims = await g.as('15', centre);
    await g.step(claims, { who: 'Billing and claims', title: 'What is missing in a claim?', do: ['Open **Claims** and the claim of **Grace Molefe**.', 'Tap **Medical aid: The patient has not agreed**, then **Signed on paper**, then **The patient says yes**.'], see: 'Before a claim leaves, the page says what the medical aid would send back.' }, async () => {
        await menu(claims, 'Claims');
        await expect(claims.getByText('What is missing most')).toBeVisible();
        await claims.getByRole('button', { name: /^Open the claim of Grace Molefe/ }).filter({ visible: true }).first().click();
        await press(claims, 'Medical aid: The patient has not agreed');
        await press(claims, 'Signed on paper');
        await press(claims, 'The patient says yes');
        await expect(done(claims)).toBeVisible();
    });
    await g.step(claims, { who: 'Billing and claims', title: 'Ask the medical aid, and get it ready', do: ['Type **Molefe G** at **Surname and first letters** and tap **Save**.', 'Tap **By phone**, **Is a member**, **Enough for this visit**, type **900** and a reference, tap **Write it down**.', 'Go back to **All claims**, open the claim again and tap **The claim is ready**.'], see: '**Everything is there**, and then **The claim is ready.**' }, async () => {
        await claims.getByLabel('Surname and first letters').fill('Molefe G');
        await press(claims, 'Save');
        await expect(done(claims)).toContainText('Saved');
        await press(claims, 'By phone');
        await press(claims, 'Is a member');
        await press(claims, 'Enough for this visit');
        await claims.getByLabel(/^How much is left/).fill('900');
        await claims.getByLabel(/^Reference/).fill('BC 77');
        await press(claims, 'Write it down');
        await expect(done(claims)).toContainText('Written down');
        await press(claims, 'All claims');
        await claims.getByRole('button', { name: /^Open the claim of Grace Molefe/ }).filter({ visible: true }).first().click();
        await press(claims, 'The claim is ready');
        await expect(done(claims)).toContainText('The claim is ready');
    });
    await g.step(claims, { who: 'Billing and claims', title: 'Send it, and it comes back', do: ['Tap **Typed on the website of the medical aid**, then **It is sent**.', 'Tap **The medical aid sent it back**, write **Wrong dependant code**, tap **Open it again**.'], see: 'The claim is open again, with the reason. Nothing gets lost.', also: ['Tap **The claim on paper** to print it.'] }, async () => {
        await press(claims, 'The claim on paper');
        await expect(claims.getByRole('heading', { name: 'Claim', exact: true })).toBeVisible();
        await press(claims, 'Back');
        await press(claims, 'Typed on the website of the medical aid');
        await press(claims, 'It is sent');
        await expect(claims.getByRole('heading', { name: 'Sent by hand' })).toBeVisible();
        await press(claims, 'The medical aid sent it back');
        await claims.getByLabel('What do they say?').fill('Wrong dependant code');
        await press(claims, 'Open it again');
        await expect(claims.getByText('The medical aid sent it back.', { exact: true })).toBeVisible();
    });
    await g.step(owner, { who: 'Owner', title: 'The doctor confirms the code', do: ['Open **Claims** and the claim of **Thulani Mabaso**.', 'Type **cough** at **Find a code**, choose the exact one, tap **I confirm these codes**.'], see: '**Confirmed.** Only a doctor can do this, never the program. The codes here are made up, real ones need a licence.' }, async () => {
        await menu(owner, 'Claims');
        await owner.getByRole('button', { name: /^Open the claim of Thulani Mabaso/ }).filter({ visible: true }).first().click();
        await owner.getByLabel(/^Find a code/).fill('cough');
        await owner.getByRole('button', { name: /^QX1\.0/ }).click();
        await press(owner, 'I confirm these codes');
        await expect(done(owner)).toContainText('Confirmed');
    });

    const me = await g.as('72', undefined, true);
    await me.goto('/me');
    await birth(me, '1989-06-14');
    await g.step(me, { who: 'Patient', title: 'Why do I pay this?', do: ['Sign in as Nomvula Khoza, birth date **14 June 1989**. Tap **See my bills**.', 'Open the bill with **Your part**.'], see: 'In plain words why the medical aid did not pay all, and how much is left: **The money at the medical aid is used up.**' }, async () => {
        await press(me, 'See my bills');
        await me.getByRole('button', { name: /Your part/ }).first().click();
        await expect(me.getByText('The money at the medical aid is used up.').first()).toBeVisible();
    });
    await g.step(desk, { who: 'Receptionist', title: 'Answer the question of the patient', do: ['Open **Bills**, **What patients pay**. Tap **Answer** at the question.', 'Write **We can split it in two.** and tap **Send my answer**.'], see: '**Your answer is there.** The patient reads it in the app.' }, async () => {
        await menu(desk, 'Bills');
        await press(desk, /^What patients pay/);
        await desk.getByRole('button', { name: /^Answer: bill/ }).first().click();
        await desk.getByLabel('Your answer').fill('The visit cost more than what was left. We can split it in two.');
        await press(desk, 'Send my answer');
        await expect(done(desk)).toContainText('Your answer is there');
        await me.reload();
        await expect(me.getByText('We can split it in two', { exact: false }).first()).toBeVisible();
    });
    await g.step(me, { who: 'Patient', title: 'Pay on the phone', do: ['Tap **Pay R145**.'], see: 'The page for paying, without the name of the patient. The money goes straight to the centre. On the test system no real money moves.' }, async () => {
        await press(me, 'Pay R145');
        await expect(me).toHaveURL(/\/pay\//);
        await expect(me.getByText('R145').first()).toBeVisible();
    });

    const money = await g.as('16', centre);
    const part = async (page: Page, name: string) => { const b = page.getByRole('navigation', { name: 'Parts of finance' }).getByRole('button', { name, exact: true }); await b.click(); await expect(b).toHaveAttribute('aria-current', 'page'); };
    await g.step(money, { who: 'Finance', title: 'Write down a cost', do: ['Open **Finance**, **Costs**, **Write down a cost**.', 'Choose **Insurance**, **R1 234,50**, from **Shield Cover**. Tap **Save the cost**.'], see: '**Written down.** Above a limit a second person says yes.' }, async () => {
        await menu(money, 'Finance');
        await part(money, 'Costs');
        await press(money, 'Write down a cost');
        await press(money, 'Insurance');
        await money.getByLabel(/^Amount/).fill('1 234,50');
        await money.getByLabel(/^From whom/).fill('Shield Cover');
        await press(money, 'Save the cost');
        await expect(done(money)).toContainText('Written down');
    });
    await g.step(money, { who: 'Finance', title: 'Compare with the bank', do: ['Tap **Bank**. At **Card money** tap **Maybe yes**.'], see: '**Matched.** The program suggests, you decide.', also: ['Tap **Read a file** and choose a file that is not from a bank: the page asks **Which column is what?** instead of guessing.'] }, async () => {
        await part(money, 'Bank');
        await press(money, /^Maybe yes: Card money/);
        await expect(done(money)).toContainText('Matched');
        await press(money, 'Read a file');
        await money.getByLabel(/^File of your bank/).setInputFiles({ name: 'photo.csv', mimeType: 'text/csv', buffer: Buffer.from('nothing') });
        await press(money, 'Read the file');
        await expect(money.getByText('Which column is what?', { exact: false }).first()).toBeVisible();
    });
    await g.step(money, { who: 'Finance', title: 'Something does not fit', do: ['Tap **Money check**. Find **A deposit was not seen at the bank**. If it is not there, tap **Month before**.', 'Tap **I looked at it**, write what you found, tap **Write it down**.'], see: 'Every day is checked. Whatever does not fit stays open until somebody says why.' }, async () => {
        await part(money, 'Money check');
        await expect(money.getByText(/days in a row$/).first()).toBeVisible();
        if (await money.getByText('A deposit was not seen at the bank').count() === 0) await press(money, 'Month before');
        await press(money, /^I looked at it: A deposit was not seen at the bank/);
        await money.getByLabel('What did you find?').fill('The bank was closed. It goes there tomorrow.');
        await press(money, 'Write it down');
        await expect(done(money)).toContainText('Written down');
    });
    const doctor = await g.as('20', centre);
    await g.step(doctor, { who: 'Doctor', title: 'My share', do: ['Open **My share** and the last month.', 'Tap **I have a question**, write it, tap **Send the question**.'], see: 'Line by line what the doctor earned, without the names of patients. **Your question is there.**' }, async () => {
        await menu(doctor, 'My share');
        await press(doctor, /^Open [A-Z][a-z]+ \d{4}$/);
        await expect(doctor.getByRole('heading', { name: 'Line by line' })).toBeVisible();
        await press(doctor, 'I have a question');
        await doctor.getByLabel(/^What do you want to know/).fill('I worked one Saturday more.');
        await press(doctor, 'Send the question');
        await expect(done(doctor)).toContainText('Your question is there');
    });

    const hospital = await g.fresh('hospital');
    const boss = await g.as('40', hospital);
    await g.step(boss, { who: 'Owner of the hospital', title: 'One bill for the whole stay', do: ['Open **Bills of stays** and the bill of **Johan Botha**.', 'Add **Material for an operation**, write why, tap **Save the draft**.'], see: 'Beds, medicine, visits and things from the theatre stand on one bill. **The draft is saved.**' }, async () => {
        await menu(boss, 'Bills of stays');
        await boss.getByRole('button', { name: /^Open the bill of the stay of Johan Botha/ }).first().click();
        await boss.getByLabel('Add something').selectOption({ label: 'Material for an operation' });
        await boss.getByLabel(/^Why\?/).fill('Written on the paper of the theatre');
        await press(boss, 'Save the draft');
        await expect(done(boss)).toContainText('The draft is saved');
    });
    await g.step(boss, { who: 'Owner of the hospital', title: 'Close it, and pay in parts', do: ['Tap **Close it**. Tick the lines that you have compared and close it.', 'Tap **Offer to pay in parts**, **On paper, signed here**, **The plan counts now**.'], see: '**The plan counts now.** An open bill never keeps anybody in hospital.' }, async () => {
        await press(boss, /^Close it: /);
        await expect(boss.getByText('Compare every line first, and tick it.')).toBeVisible();
        await boss.getByRole('checkbox', { name: 'I have compared every line' }).click();
        const other = boss.getByRole('checkbox', { name: /^I have looked at the other bill/ });
        if (await other.count()) await other.click();
        await press(boss, /^Close it: /);
        await expect(done(boss)).toContainText('Nothing went out by itself');
        await press(boss, 'Offer to pay in parts');
        await press(boss, 'On paper, signed here');
        await press(boss, 'The plan counts now');
        await expect(done(boss)).toContainText('The plan counts now');
    });
    const manager = await g.as('52', hospital);
    await g.step(manager, { who: 'Case manager', title: 'The medical aid says no to more days', do: ['Open **Beds**, **Days and costs**, and the case of **Bongani Dlamini**.', 'Tap **I have asked for more days**, **Phone**, choose a day in four days, write why, tap **Write it down**.', 'Tap **Write down the answer**, **No**, and write what happens now.'], see: '**The patient stays as long as the doctors say.** Nobody goes home because of an answer.' }, async () => {
        await menu(manager, 'Beds');
        await press(manager, 'Days and costs');
        await press(manager, 'Open the case of Bongani Dlamini');
        await press(manager, 'I have asked for more days');
        await press(manager, 'Phone');
        await manager.getByLabel('Until which day?').fill(inDays(4));
        await manager.getByLabel(/^Why are more days needed\?/).fill('Dr Zulu: the wound needs care');
        await press(manager, 'Write it down');
        await expect(done(manager)).toBeVisible();
        await press(manager, 'Write down the answer');
        await press(manager, 'No');
        await expect(manager.getByText('The patient stays as long as the doctors say.')).toBeVisible();
        await manager.getByLabel(/^Number of the answer/).fill('N-1');
        await manager.getByLabel(/^What happens now\?/).fill('Dr Zulu calls their doctor');
        await press(manager, 'Write down the answer');
        await expect(manager.getByText('Dr Zulu calls their doctor').first()).toBeVisible();
    });
    await g.step(manager, { who: 'Case manager', title: 'The claim of a stay', do: ['Open **Bills of stays**, **Claims of stays**, and the claim of **Farai Moyo**.'], see: 'What does not fit, before it is sent: **the stay was 2 days longer than the yes.**' }, async () => {
        await menu(manager, 'Bills of stays');
        await press(manager, 'Claims of stays');
        await press(manager, /^Open the claim of Farai Moyo/);
        await expect(manager.getByText('The stay was 2 days longer than the yes.')).toBeVisible();
    });
    g.end();
});
