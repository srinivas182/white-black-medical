import { expect, test } from 'vitest';
import stock from '../store.json' with { type: 'json' };
import { cheapest, compareRows, orderRules, pieces, stageTitle, payStateTitle } from './order';
import type { ShopProduct } from './shop';

const product = (change: Partial<ShopProduct>): ShopProduct => ({ id: 'a', name: 'Gloves', brand: '', unit: 'box of 100', group: 'gloves', price: 11_500, photo: null, vendor: { id: 'v', name: 'Ubuntu' }, stock: 'here', days: 2, number: 1, code: '', about: '', photos: [], facts: [], sterile: false, setup: false, warranty: 0, vat: null, kind: 'Class A', licences: [], checked: '', returnDays: 14, about_vendor: '', town: '', similar: [], ...change });
const words = { money: (c: number) => `R${c / 100}`, stock: (p: ShopProduct) => `${p.days} days`, back: (p: ShopProduct) => `${p.returnDays}` };

test('compares a box of 100 with a box of 50 by the piece', () => {
    expect([pieces('box of 100'), pieces('Pack of 12 pairs'), pieces('each'), pieces('made of steel')]).toEqual([100, 12, 1, 1]);
    const two = [product({}), product({ id: 'b', unit: 'box of 50', price: 6_500 })];
    expect(cheapest(two)).toBe('a');
    expect(cheapest([product({}), product({ id: 'b' })])).toBeNull();
    expect(cheapest([two[0]!, product({ id: 'c', group: 'furniture', price: 1 })])).toBeNull();
    expect(compareRows(two, words).find((r) => r.title === 'Price of one piece')?.values).toEqual(['about R1.15', 'about R1.3']);
});

test('puts the same fact in one row, and says when a vendor did not give it', () => {
    const rows = compareRows([product({ facts: [{ title: 'Size', value: 'M' }] }), product({ id: 'b', facts: [{ title: 'size ', value: 'M' }] }), product({ id: 'c' })], words);
    expect(rows.filter((r) => r.title.toLowerCase().trim() === 'size')).toEqual([{ title: 'size', values: ['M', 'M', 'Not said'], same: false }]);
    expect(rows.find((r) => r.title === 'Vendor')?.same).toBe(true);
});

test('has only groups that exist, and words for each state', () => {
    const groups = stock.groups.map((g) => g.key);
    for (const n of orderRules.needs) for (const i of n.items) if (i.group) expect(groups).toContain(i.group);
    expect(stageTitle('on_way')).toBe('On the way');
    expect(payStateTitle({ pay: 'open', stage: 'cancelled' })).toBeNull();
});
