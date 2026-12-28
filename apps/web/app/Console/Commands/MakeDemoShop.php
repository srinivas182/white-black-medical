<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Centres\Centre;
use App\Country\Country;
use App\Demo\DemoAfterSale;
use App\Demo\DemoDelivery;
use App\Identity\Account;
use App\Identity\HqMember;
use App\Identity\Phone;
use App\Shop\Branches;
use App\Shop\Licences;
use App\Shop\Products;
use App\Shop\StockBook;
use App\Shop\Vendor;
use App\Shop\VendorMember;
use App\Shop\VendorMoney;
use App\Shop\Vendors;
use App\Shop\VendorTeam;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

#[Signature('demo:shop {phone} {name=Ubuntu Medical Supplies} {--asking : HQ has not answered yet} {--branches= : With three branches and goods in them. The phone of the manager of the first one} {--crew= : Phone of somebody who packs, drives and sets up in the first branch} {--centre= : Phone of the owner of a demo centre that has ordered there} {--after : With machines, repairs, a loan, returns and prices}')]
#[Description('Open a made-up vendor with products on a test system')]
final class MakeDemoShop extends Command
{
    /** Picture, name, brand, group, class, unit, price in cents, stock, days, words */
    private const array GOODS = [
        ['gloves', 'Nitrile gloves, powder free', 'Handi', 'gloves', 'a-simple', 'box of 100', 11_500, 'here', 2, 'surgical hand protection'],
        ['monitor', 'Blood pressure monitor, arm', 'Pulso', 'checks', 'b', 'each', 89_000, 'here', 2, 'BP machine'],
        ['stethoscope', 'Stethoscope, two sides', 'Klara', 'checks', 'a-simple', 'each', 64_500, 'here', 3, 'heart lungs listen'],
        ['thermometer', 'Digital thermometer, fast', 'Pulso', 'checks', 'a', 'each', 14_900, 'here', 2, 'fever temperature'],
        ['strips', 'Blood sugar meter with 50 strips', 'Glyco', 'tests', 'c', 'set', 42_000, 'here', 3, 'glucose diabetes'],
        ['syringes', 'Syringe 5 ml with needle', 'Handi', 'needles', 'a', 'box of 100', 18_750, 'here', 2, 'injection'],
        ['bed', 'Examination bed with lifting head', 'Stable', 'furniture', 'a-simple', 'each', 485_000, 'order', 14, 'couch table'],
        ['autoclave', 'Steriliser 18 litres', 'Vapor', 'clean', 'b', 'each', 2_890_000, 'order', 21, 'autoclave'],
        ['fridge', 'Vaccine fridge 130 litres', 'Polar', 'cold', 'none', 'each', 3_475_000, 'order', 28, 'cold chain'],
        ['chair', 'Wheelchair, folds', 'Stable', 'moving', 'a-simple', 'each', 329_900, 'here', 5, 'mobility'],
        ['ultrasound', 'Ultrasound with one probe', 'Sono', 'pictures', 'b', 'each', 12_450_000, 'order', 35, 'echo pregnancy scan'],
    ];

    public function handle(Vendors $vendors, Licences $licences, Products $products, VendorMoney $money, Branches $branches, StockBook $book, VendorTeam $team, DemoDelivery $delivery, DemoAfterSale $after): int
    {
        if (app()->isProduction() || ! config()->boolean('platform.demo')) {
            $this->components->error('Only for test systems.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($vendors, $licences, $products, $money, $branches, $book, $team, $delivery, $after): void {
            DB::select("select pg_advisory_xact_lock(hashtext('demo:centre'))");
            $hq = HqMember::query()->first() ?? HqMember::create(['account_id' => Account::forPhone(Phone::from(Country::here()->test ? Phone::demo('9999') : '0800000000'))->id, 'name' => 'Lindiwe Maseko', 'role' => 'hq-super-admin']);
            $name = (string) $this->argument('name');
            $vendor = $vendors->register(Account::forPhone(Phone::from((string) $this->argument('phone'))), 'Zanele Mthembu', 'ZA', ['name' => $name, 'company' => "{$name} (Pty) Ltd", 'company_number' => sprintf('2019/%06d/07', random_int(0, 999_999)), 'vat_number' => '4123456789', 'town' => 'Durban', 'phone' => '+27315550100']);
            $by = $vendor->members()->firstOrFail();
            $vendors->update($vendor, ['name' => $vendor->name, 'company' => $vendor->company, 'company_number' => $vendor->company_number, 'vat_number' => $vendor->vat_number, 'town' => 'Durban', 'phone' => $vendor->phone, 'about' => 'We bring supplies to clinics in all nine provinces, and show your staff how to use each machine.', 'return_days' => 14], $by);
            $asking = (bool) $this->option('asking');
            $today = now(Country::zone());

            if (! $asking) {
                $vendors->check($vendor, Vendor::CHECKS, $hq);
                $vendors->decide($vendor, 'approve', null, $hq);
                $money->ask($vendor, "Test bank\nAccount: {$vendor->company}\nNumber: 0000 111 222", $by);
                $money->saveWays($vendor, ['first', 'delivery', 'later'], 30, 2, $by);
            }

            foreach ($asking ? [['device', 400]] : [['device', 45], ['radiation', 900]] as [$kind, $days]) {
                $licence = $licences->add($vendor, $kind, $kind === 'device' ? '00012345MD' : 'RC 40/2291', $today->copy()->addDays($days)->toDateString(), $this->picture('paper'), $by);
                $asking || $licences->decide($licence, true, null, $hq);
            }

            foreach (array_reverse($asking ? array_slice(self::GOODS, 0, 3) : self::GOODS) as $i => [$picture, $title, $brand, $group, $class, $unit, $cents, $stock, $days, $words]) {
                $product = $products->add($vendor->refresh(), [
                    'name' => $title, 'brand' => $brand, 'code' => strtoupper(substr($brand, 0, 2)).'-'.(100 + $i), 'group' => $group, 'about' => "{$title} for daily work in a clinic. Easy to clean, with a manual in plain English. Made up for a test, not a real product.",
                    'words' => $words, 'unit' => $unit, 'kind' => $class, 'radiation' => $picture === 'ultrasound', 'sterile' => $picture === 'syringes', 'setup' => $cents > 1_000_000, 'warranty' => $cents > 50_000 ? 24 : 0,
                    'facts' => [['title' => 'Made in', 'value' => 'South Africa'], ['title' => 'In the box', 'value' => 'Product, manual, card for the guarantee']],
                ], ['price_cents' => $cents, 'stock' => $stock, 'days' => $days], $by);
                $product = $products->addPhoto($product, $this->picture($picture));
                $products->send($product, $by);
                $asking || $products->decide($product->refresh(), true, null, $products->mark($product), $hq);
                // Some interest, so the charts of the vendor are not empty.
                $asking || DB::table('product_views')->insert(array_map(fn (int $ago): array => ['product_id' => $product->id, 'day' => $today->copy()->subDays($ago)->toDateString(), 'views' => 1 + ($ago * 7 + $i * 5) % 9], range(1, 13)));
            }

            is_string($this->option('branches')) && $this->fillBranches($vendor->refresh(), $by, $this->option('branches'), $branches, $book, $team);

            if (is_string($this->option('crew'))) {
                $branch = $vendor->branches()->with('vendor')->orderBy('created_at')->orderBy('id')->where('town', 'Soweto')->sole();
                $crew = $delivery->open($vendor->refresh(), $branch, $this->option('crew'))->load(['vendor', 'branch']);
                $centre = is_string($this->option('centre')) ? DB::table('workplaces')->where('account_id', Account::forPhone(Phone::from($this->option('centre')))->id)->value('centre_id') : null;
                is_string($centre) && $delivery->fill($vendor, $branch, $crew, $by, Centre::query()->findOrFail($centre));
                is_string($centre) && $this->option('after') && $after->fill($vendor, $branch, $crew, $by, Centre::query()->findOrFail($centre));
            }
        });
        $this->components->info('The shop is ready. Sign in with the phone number.');

        return self::SUCCESS;
    }

    /** Soweto has little, Durban has most, Cape Town has a batch that ends soon. */
    private function fillBranches(Vendor $vendor, VendorMember $by, string $phone, Branches $branches, StockBook $stock, VendorTeam $team): void
    {
        $day = fn (int $ahead): string => now(Country::zone())->addDays($ahead)->toDateString();
        $goods = $vendor->products()->with('vendor')->get()->keyBy('name');

        foreach ([
            ['Soweto branch', 'Soweto', '011 555 0141', ['Johannesburg', 'Lenasia', 'Roodepoort'], [['Nitrile gloves, powder free', 'GL-2207', 400, 14], ['Nitrile gloves, powder free', 'GL-2301', 640, 60], ['Syringe 5 ml with needle', 'SY-118', 200, 45], ['Stethoscope, two sides', '', null, 8], ['Digital thermometer, fast', 'TH-55', null, 30]]],
            ['Durban warehouse', 'Durban', '031 555 0142', ['Pinetown', 'Umlazi', 'Pietermaritzburg'], [['Nitrile gloves, powder free', 'GL-2301', 640, 900], ['Syringe 5 ml with needle', 'SY-120', 700, 600], ['Stethoscope, two sides', '', null, 40], ['Blood pressure monitor, arm', 'BP-9', null, 25], ['Blood sugar meter with 50 strips', 'ST-31', 300, 80], ['Wheelchair, folds', '', null, 6]]],
            ['Cape Town branch', 'Cape Town', '021 555 0143', ['Bellville', 'Khayelitsha', 'Stellenbosch'], [['Nitrile gloves, powder free', 'GL-2109', 40, 35], ['Blood sugar meter with 50 strips', 'ST-28', 50, 12], ['Digital thermometer, fast', 'TH-55', null, 20]]],
        ] as $i => [$name, $town, $tel, $places, $shelf]) {
            $branch = $branches->save($vendor, null, ['name' => $name, 'town' => $town, 'phone' => $tel, 'places' => $places], $by)->load('vendor');

            foreach ($shelf as [$product, $batch, $ahead, $amount]) {
                $stock->add($branch, $goods[$product] ?? throw new RuntimeException('No product.'), $batch, $ahead === null ? null : $day($ahead), $amount, 'First count', $by);
            }

            $i === 0 && $team->invite($vendor, Phone::from($phone), 'Bongani Sithole', VendorMember::BRANCH, $by, $branch);
        }
    }

    private function picture(string $name): string
    {
        return (string) file_get_contents(resource_path("demo/shop/{$name}.jpg"));
    }
}
