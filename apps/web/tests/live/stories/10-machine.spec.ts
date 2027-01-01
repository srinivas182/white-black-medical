import { expect, test } from '@playwright/test';
import { done, Guide, menu, press } from './guide';

test('10. buy a machine, and keep it well', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 10, title: 'Buy a machine, and keep it well', goal: 'From the shop window to the service five years later. The centre pays the vendor directly.',
        people: [['Owner of the centre', '02'], ['Orders and products of the shop', '63'], ['Owner of the shop', '60'], ['Branch manager', '61'], ['Vendor manager at HQ', '07'], ['Sales agent', '64'], ['Returns officer', '65'], ['Order and delivery manager at HQ', '08'], ['Driver', '62, works in the delivery app']],
        say: 'You see the price, the licence and the service before you buy. And when a machine shows wrong numbers, one tap takes it out of use for everybody.',
        ask: ['Where do you buy today, and what goes wrong?', 'Who knows when your machines need their next service?'],
    });
    const shop = await g.fresh('shop');
    const owner = await g.as('02', 'Sunrise');
    const find = async (words: string) => { await menu(owner, 'Store'); await owner.getByLabel('Name, brand or use').fill(`${words} ${shop}`); await press(owner, 'Find'); await expect(owner.getByRole('status').filter({ hasText: /product/ })).toBeVisible(); };
    await g.step(owner, { who: 'Owner of the centre', title: 'Compare', do: ['Open **Store**. Type **Ubuntu** and tap **Find**.', 'Tap **Compare** at three products, for example the monitor, the thermometer and the stethoscope. Tap **Compare 3**.'], see: '**Next to each other**: price, licence, guarantee and days until it is there.', also: ['Tap **A new consulting room**: a list of everything that such a room needs.'] }, async () => {
        await menu(owner, 'Store');
        await press(owner, 'A new consulting room');
        await expect(owner.getByRole('heading', { name: 'Stethoscope' }).first()).toBeVisible();
        await press(owner, 'Back to the store');
        await find('');
        for (const n of ['Blood pressure monitor, arm', 'Digital thermometer, fast', 'Stethoscope, two sides']) await press(owner, `Compare ${n}`);
        await press(owner, 'Compare 3');
        await expect(owner.getByRole('heading', { name: 'Next to each other' })).toBeVisible();
    });
    await g.step(owner, { who: 'Owner of the centre', title: 'Fill the basket', do: ['Tap **Put Stethoscope in the basket**.', 'Go back to the store, find **gloves**, take two and tap **Put in the basket**.'], see: '**It is in your basket.**' }, async () => {
        await press(owner, /^Put Stethoscope, two sides/);
        await expect(done(owner)).toContainText('It is in your basket');
        await find('gloves');
        await press(owner, /^Nitrile gloves, powder free, R/);
        await press(owner, 'One more of Nitrile gloves, powder free');
        await press(owner, 'Put in the basket');
        await expect(done(owner)).toContainText('It is in your basket');
    });
    await g.step(owner, { who: 'Owner of the centre', title: 'Order', do: ['Tap **Basket**. Type where it goes, tap **Go on to pay**.', 'Choose **Bank transfer before sending** and tap **Yes, order**.'], see: '**The order is out.** The money goes to the account of the vendor, never to us.', also: ['Do not choose how you pay: the page asks for it.'] }, async () => {
        await press(owner, /^Basket/);
        await owner.getByLabel('Where does it go?').fill('12 Vilakazi Street, Soweto');
        await press(owner, 'Go on to pay');
        await press(owner, /^Yes, order for R/);
        await expect(owner.getByText(/^Choose how you pay/).first()).toBeVisible();
        await owner.getByRole('radio', { name: /^Bank transfer before sending/ }).check();
        await press(owner, /^Yes, order for R/);
        await expect(done(owner)).toContainText('The order is out');
    });
    await press(owner, /^Order \d+/);
    await owner.waitForURL(/orders\/[0-9a-f-]{36}/);
    const order = owner.url();
    const nr = (await owner.getByRole('heading', { level: 1 }).innerText()).match(/\d+$/)?.[0] ?? '';
    console.log('  order', nr);
    const staff = await g.as('63', shop);
    await g.step(staff, { who: 'Orders of the shop', title: 'Say yes', do: ['Open **Orders** and the new order.', 'Type the number of your invoice, **INV-204**, and tap **Yes, we deliver**.'], see: '**You said yes.** The centre sees the bank account of the shop now.' }, async () => {
        await menu(staff, 'Orders');
        await press(staff, new RegExp(`${nr}`));
        await staff.getByLabel(/^Number of your invoice/).fill('INV-204');
        await press(staff, 'Yes, we deliver');
        await expect(done(staff)).toContainText('You said yes');
    });
    await g.step(owner, { who: 'Owner of the centre', title: 'Pay the vendor', do: ['Open **Store**, **Orders**, and this order. Read the account of the shop.', 'Tap **We have paid**. No real money is needed here.'], see: '**Written down.**' }, async () => {
        await owner.goto(order);
        await expect(owner.getByRole('heading', { name: 'Now pay the vendor' })).toBeVisible();
        await press(owner, 'We have paid');
        await expect(done(owner)).toContainText('Written down');
    });
    await g.step(staff, { who: 'Orders of the shop', title: 'Send it', do: ['Tap **The money is there**.', 'Look which batches to take from the shelf. Type who brings it and tap **It is on the way**.'], see: '**It is on the way.** With the batch, a bad box can be found again later.' }, async () => {
        await staff.reload();
        await press(staff, 'The money is there');
        await expect(done(staff)).toContainText('The money is there');
        await staff.getByLabel(/^Who brings it/).fill('Own driver');
        await press(staff, 'It is on the way');
        await expect(done(staff)).toContainText('It is on the way');
    });
    await g.step(owner, { who: 'Owner of the centre', title: 'One box is torn', do: ['Tap **It is here**. Then tap **Something is not right**, **It is broken**, and one box of gloves.', 'Write **One box is torn** and tap **Tell the vendor**.'], see: '**The vendor knows it now.**' }, async () => {
        await owner.reload();
        await press(owner, 'It is here');
        await expect(done(owner)).toContainText('It arrived');
        await press(owner, 'Something is not right');
        await press(owner, /^It is broken/);
        await press(owner, 'One more of Nitrile gloves, powder free');
        await owner.getByLabel('What do you see?').fill('One box is torn');
        await press(owner, 'Tell the vendor');
        await expect(done(owner)).toContainText('The vendor knows it now');
    });
    await g.step(staff, { who: 'Orders of the shop', title: 'Say no', do: ['Open the order again. Tap **We say no**, write **It was fine when it left**, tap **Say no**.'], see: '**You said no.** The centre can ask HQ to decide.' }, async () => {
        await staff.reload();
        await press(staff, 'We say no');
        await staff.getByLabel('Why not?').fill('It was fine when it left');
        await press(staff, 'Say no');
        await expect(done(staff)).toContainText('You said no');
    });
    await g.step(owner, { who: 'Owner of the centre', title: 'Ask HQ', do: ['Tap **Ask HQ to decide**, write what happened, tap it again.'], see: '**We look at it.**' }, async () => {
        await owner.reload();
        await press(owner, 'Ask HQ to decide');
        await owner.getByLabel('What happened?').fill('The box was torn when the driver gave it to us');
        await press(owner, 'Ask HQ to decide');
        await expect(done(owner)).toContainText('We look at it');
    });
    const hq = await g.as('07', /HQ/);
    await g.step(hq, { who: 'Vendor manager at HQ', title: 'Decide', do: ['Open **Store** and tap **Decide** at this order.', 'Choose **The centre**, write why, tap **Tell both sides**.'], see: '**Decided.** HQ is only the referee. The vendor sends the money back.' }, async () => {
        await menu(hq, 'Store');
        await hq.getByRole('button', { name: new RegExp(`^Decide about order.*${nr}`) }).filter({ visible: true }).first().click();
        await press(hq, /^The centre, /);
        await hq.getByLabel('Why?').fill('It was broken on the way. The vendor pays for that.');
        await press(hq, 'Tell both sides');
        await expect(done(hq)).toContainText('Decided');
    });
    await g.step(staff, { who: 'Orders of the shop', title: 'Send the money back', do: ['Tap **We sent the money back**, type the number **CN-12** of the credit note, tap it again.'], see: '**Good.** The centre taps **It is solved**, and the order is closed.' }, async () => {
        await staff.reload();
        await press(staff, 'We sent the money back');
        await staff.getByLabel(/^Number of your credit note/).fill('CN-12');
        await press(staff, 'We sent the money back');
        await expect(done(staff)).toContainText('Good');
        await owner.reload();
        await press(owner, 'It is solved');
        await expect(done(owner)).toContainText('Solved');
    });

    const branch = await g.as('61', shop);
    await g.step(branch, { who: 'Branch manager', title: 'Plan the driver', do: ['Open **Deliveries**. One came back: **nobody was there**. Tap **Plan it again**.', 'Choose the driver **Thandi Nkosi** and tap **Save the plan**.'], see: '**Planned.** The driver sees it in the delivery app, and the centre gets a code for the door.' }, async () => {
        await menu(branch, 'Deliveries');
        await press(branch, 'Plan it again');
        await branch.getByLabel('Driver', { exact: true }).selectOption({ label: 'Thandi Nkosi' });
        await press(branch, 'Save the plan');
        await expect(done(branch)).toContainText('Planned');
    });
    await g.step(branch, { who: 'Branch manager', title: 'Count the shelf', do: ['Open **My branch**. Tap **Count** at the gloves.', 'Type **12** and why it is different. Tap **Save the count**.'], see: '**Counted.** The store shows the centre only what is really there.' }, async () => {
        await menu(branch, 'My branch');
        await branch.getByRole('button', { name: /^Count batch .* of Nitrile gloves/ }).filter({ visible: true }).first().click();
        await branch.getByLabel('I counted').fill('12');
        await branch.getByLabel('Why is it different?').fill('2 boxes are wet');
        await press(branch, 'Save the count');
        await expect(done(branch)).toContainText('Counted');
    });

    await g.step(owner, { who: 'Owner of the centre', title: 'A machine shows wrong numbers', do: ['Open **Machines** and tap **Open it** at the heart monitor.', 'Say yes to the price of the repair. Then tap **Stop it now**, **It shows wrong numbers**, **Take it out of use**.'], see: '**Nobody may use it now.**' }, async () => {
        await menu(owner, 'Machines');
        await press(owner, 'Open it');
        await press(owner, /^Yes, for R1.450/);
        await expect(done(owner)).toContainText('You said yes');
        await press(owner, 'Stop it now');
        await press(owner, 'It shows wrong numbers');
        await press(owner, 'Take it out of use');
        await expect(done(owner)).toContainText('Nobody may use it now');
    });
    await g.step(owner, { who: 'Owner of the centre', title: 'The whole life of a machine', do: ['Go back to **Machines** and open **Steriliser 23 litres**.', 'Tap **Open report**.'], see: 'Every service, every repair, the loan machine and the paper of the technician: **Service: done and tested.**' }, async () => {
        await owner.getByRole('main').getByRole('button', { name: 'Machines', exact: true }).first().click();
        await press(owner, /^Open Steriliser 23 litres/);
        await press(owner, /^Open report/);
        await expect(owner.getByRole('heading', { name: 'Service: done and tested' })).toBeVisible();
    });
    const boss = await g.as('60', shop);
    await g.step(boss, { who: 'Owner of the shop', title: 'Service costs something', do: ['Open **Service**. Tap **Free, or a price**, **It costs something**.', 'Type **850** and what is in the price. Tap **Send the price**.'], see: '**The price is out.** Nobody begins before the centre says yes.' }, async () => {
        await menu(boss, 'Service');
        await press(boss, 'Free, or a price');
        await press(boss, /^It costs something/);
        await boss.getByRole('textbox', { name: /^Price/ }).fill('850');
        await boss.getByLabel('What is in the price?').fill('The way and a new alarm');
        await press(boss, 'Send the price');
        await expect(done(boss)).toContainText('The price is out');
    });
    await g.step(boss, { who: 'Owner of the shop', title: 'Change a price', do: ['Open **Products** and the **Digital thermometer**. Type **99,50** at the price, tap **Save price and stock**.'], see: '**Price and stock are saved.** Every centre sees the new price at once. Old orders keep the old one.' }, async () => {
        await menu(boss, 'Products');
        await press(boss, /^Open Digital thermometer/);
        await boss.getByLabel(/^Price with VAT/).fill('99,50');
        await press(boss, 'Save price and stock');
        await expect(done(boss)).toContainText('Price and stock are saved');
    });
    await g.step(boss, { who: 'Owner of the shop', title: 'Somebody wants another bank account', do: ['Open **Getting paid**. Type **Other bank, Number 123456** at **New account** and tap **Ask to change it**.'], see: '**The change is on its way.** Another admin has to say yes and it waits 24 hours, alone 72 hours. So a thief cannot turn the money around in one night.' }, async () => {
        await menu(boss, 'Getting paid');
        await boss.getByLabel('New account').fill('Made-up bank\nNumber 123456');
        await press(boss, 'Ask to change it');
        await expect(done(boss)).toContainText('The change is on its way');
    });
    const back = await g.as('65', shop);
    await g.step(back, { who: 'Returns officer', title: 'Something comes back', do: ['Open **Returns** and tap **Take back**.', 'Write how it comes back and tap **We take it back**.'], see: '**You take it back.** It is looked at, and then mended, sold or thrown away, with a reason.' }, async () => {
        await menu(back, 'Returns');
        await press(back, /^Take back from order/);
        await back.getByLabel('How does it come back?').fill('We fetch it tomorrow');
        await press(back, 'We take it back');
        await expect(done(back)).toContainText('You take it back');
    });
    const agent = await g.as('64', shop);
    await g.step(agent, { who: 'Sales agent', title: 'A price for one customer', do: ['Tap **Write a price**. Type **99000** and what else is in it.', 'Tap **Send it to head office**.'], see: '**Head office looks at it.** Below a limit an agent cannot decide alone.' }, async () => {
        await press(agent, 'Write a price');
        await agent.getByLabel('Price of one').fill('99000');
        await agent.getByLabel(/^What else is in it/).fill('With training for two nurses');
        await press(agent, 'Send it to head office');
        await expect(done(agent)).toContainText('Head office looks at it');
    });
    await g.step(boss, { who: 'Owner of the shop', title: 'Say yes to the price', do: ['Open **Prices**, tap **Look at it**, then **Yes, send it**.'], see: '**The price is out.** The centre finds it under **Store**, **Your own price**, and can order with one tap.' }, async () => {
        await menu(boss, 'Prices');
        await press(boss, 'Look at it');
        await press(boss, /^Yes, send it for R99.000/);
        await expect(done(boss)).toContainText('The price is out');
    });
    const late = await g.as('08', /HQ/);
    await g.step(late, { who: 'Order and delivery manager at HQ', title: 'Nobody waits for ever', do: ['Open **Late orders**.'], see: 'Orders that no vendor has answered in time. HQ can offer another vendor, and the centre chooses.' }, async () => {
        await menu(late, 'Late orders');
        await expect(late.getByRole('heading', { level: 2 }).first()).toBeVisible();
    });
    g.end();
});
