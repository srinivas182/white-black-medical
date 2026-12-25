import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);
const enter = async (page: Page, phone: string, name: string) => {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(name) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(name) }).click();
};

test('the office plans drivers and machines, and the centre has the code and the certificate', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, seller, manager, crew, other] = [number(), number(), number(), number(), number()];
    const [centre, shop] = [`Door ${owner.slice(4)}`, `Ubuntu ${seller.slice(3)}`];
    artisan('demo:centre', owner, centre);
    artisan('demo:shop', seller, shop, `--branches=${manager}`, `--crew=${crew}`, `--centre=${owner}`);

    // The manager of the branch
    await enter(page, manager, shop);
    await menu(page, 'Deliveries');
    await expect(page.getByRole('heading', { name: '1 thing needs you' })).toBeVisible();
    await expect(page.getByText('Came back: nobody was there. The gate was closed')).toBeVisible();
    await looksRight(page, 'deliveries');
    await page.getByRole('button', { name: 'Plan it again' }).click();
    await page.getByLabel('Driver', { exact: true }).selectOption({ label: 'Thandi Nkosi' });
    await page.getByRole('button', { name: 'Save the plan' }).click();
    await expect(done(page)).toContainText('Planned');
    await page.getByRole('button', { name: `Plan Steriliser 18 litres at ${centre}` }).last().click();
    await page.getByRole('button', { name: 'Save the plan' }).click();
    await expect(page.getByText('Choose a technician.')).toBeVisible();
    await page.getByLabel('Technician', { exact: true }).selectOption({ label: 'Thandi Nkosi' });
    await page.getByRole('button', { name: 'Save the plan' }).click();
    await expect(done(page)).toContainText('The centre gets a message');

    await page.getByRole('button', { name: 'Invite', exact: true }).click();
    await page.getByLabel('Name', { exact: true }).fill('Sizwe Mabaso');
    await page.getByLabel('Phone number').fill(other);
    await page.getByRole('button', { name: 'Send the invitation' }).click();
    await expect(page.getByText('Choose the work.')).toBeVisible();
    await page.getByRole('button', { name: /^Driver/ }).click();
    await looksRight(page, 'crew-invite');
    await page.getByRole('button', { name: 'Send the invitation' }).click();
    await expect(done(page)).toContainText('Invited');
    await page.getByRole('button', { name: 'Stop the access of Sizwe Mabaso' }).click();
    await page.getByRole('button', { name: 'Yes, stop' }).click();
    await expect(done(page)).toContainText('The app is closed for this person');

    await page.getByRole('button', { name: /^Labels of order/ }).first().click();
    await expect(page.getByRole('img', { name: 'Code of box 1' })).toBeVisible();
    await looksRight(page, 'labels');
    await page.getByRole('button', { name: 'Back' }).click();
    await expect(page.getByRole('heading', { name: 'Delivery', exact: true })).toBeVisible();
    await looksRight(page, 'vendor-trip');

    // The centre
    const buyer = await someone(browser);
    await enter(buyer, owner, centre);
    await buyer.goto('/centre/store/orders');
    const ids = execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole()->id; $o = App\\Buying\\Order::ofCentre($c); echo (clone $o)->where('stage', 'on_way')->orderBy('number')->value('id').' '.App\\Delivery\\SetupJob::query()->whereIn('order_id', $o->select('id'))->value('order_id');`]).toString().trim().split(' ');
    await buyer.goto(`/centre/store/orders/${ids[0]}`);
    await expect(buyer.getByRole('heading', { name: 'Thandi is on the way' })).toBeVisible();
    await expect(buyer.getByTestId('door-code')).toHaveText(/^\d{3} \d{3}$/);
    await looksRight(buyer, 'door-code');
    // The technician comes without the code, so the centre signs on this page.
    execFileSync('php', ['artisan', 'tinker', '--execute', `$j = App\\Delivery\\SetupJob::query()->where('order_id', '${ids[1]}')->orderBy('number')->firstOrFail(); $m = App\\Delivery\\CrewMember::query()->findOrFail($j->technician_id); DB::transaction(fn () => app(App\\Delivery\\SetupDesk::class)->finish($j, ['key' => (string) str()->uuid(), 'at' => null, 'late' => false, 'serial' => $j->sent_serial, 'checks' => ['whole' => 'ok', 'power' => 'ok', 'works' => 'ok', 'alarms' => 'not', 'measures' => 'ok', 'manual' => 'ok', 'shown' => 'ok'], 'reading' => '134 and 134,2 °C', 'words' => '', 'next_on' => now()->addYear()->toDateString(), 'name' => 'Nomsa Dlamini', 'code' => ''], false, null, $m));`]);
    await buyer.goto(`/centre/store/orders/${ids[1]}`);
    await expect(buyer.getByText('Proof of delivery')).toBeVisible();
    await looksRight(buyer, 'machines');
    await buyer.getByRole('button', { name: 'It works, we sign' }).click();
    await expect(done(buyer)).toContainText('Signed');
    await buyer.getByRole('button', { name: 'Open the certificate' }).click();
    await expect(buyer.getByRole('heading', { name: 'Set up and tested' })).toBeVisible();
    await expect(buyer.getByText('134 and 134,2 °C')).toBeVisible();
    await looksRight(buyer, 'certificate');
    await buyer.close();
});
