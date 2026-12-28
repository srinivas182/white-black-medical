import { afterEach, describe, expect, it } from 'vitest';
import countries from '../countries.json';
import { readDiscount } from './bill';
import { planParts } from './matching';
import kit from '../country-kit.json';
import { callNow, firstIdKind, idKinds, land, localPhone, money, plain, readMoney, setLand, shortMoney, step, todayHere, wholeMoney } from './place';

afterEach(() => setLand('ZA'));

describe('the country of this installation', () => {
    it('writes South Africa as always', () => {
        expect([money(152_050), money(-500), money(0), plain(12_345), shortMoney(250_000)]).toEqual(['R1 520,50', '−R5', 'R0', '12 345', 'R3k']);
        expect([localPhone('+27821234567'), firstIdKind(), callNow(), step()]).toEqual(['082 123 4567', 'za', '10177, 112', 1]);
        expect([readMoney('R 1 520,5'), readMoney('1,520'), readDiscount('R50', 10_000)]).toEqual([152_050, null, 5_000]);
        expect(todayHere(new Date('2027-01-01T22:30:00Z'))).toBe('2027-01-02');
    });
    it('writes another country in its own way', () => {
        setLand('XT');
        expect([money(152_050), money(99_900_000), plain(12_345), step()]).toEqual(['T$1.521', 'T$999.000', '12.345', 100]);
        expect([localPhone('+99972345678'), localPhone('+27821234567'), callNow()]).toEqual(['7234 5678', '+27821234567', '000']);
        expect(idKinds()).toEqual({ xt: 'Card of Testland', passport: 'Passport', none: 'No ID now' });
        expect([readMoney('T$ 1 520'), readMoney('15,50'), wholeMoney(550), readDiscount('10%', 5_500)]).toEqual([152_000, null, 600, 600]);
        expect(planParts(10_000, 3, '2027-01-31').map((p) => p.cents)).toEqual([3_400, 3_300, 3_300]);
        // 5 hours and 45 minutes before world time.
        expect(todayHere(new Date('2027-01-01T18:20:00Z'))).toBe('2027-01-02');
    });
    it('keeps what it has when the code is unknown', () => { setLand('??'); expect(land().code).toBe('ZA'); });
});

describe('the files', () => {
    it('has all rules for each country, and only one that is made up', () => {
        const keys = Object.keys(countries[0]!).sort();
        for (const c of countries) { expect(Object.keys(c).sort()).toEqual(keys); expect(c.emergency.length).toBeGreaterThan(0); expect(new RegExp(c.offices.council.pattern).test(c.offices.council.example)).toBe(true); expect(c.phone.example.replace(/\s/g, '')).toHaveLength(c.phone.length + c.phone.trunk.length); }
        expect(countries.filter((c) => c.test).map((c) => c.code)).toEqual(['XT']);
    });
    it('knows who can answer each point', () => {
        for (const i of kit.items) { expect(Object.keys(kit.works)).toContain(i.work); expect(kit.groups.map((g) => g.key)).toContain(i.group); }
        expect(new Set(kit.items.map((i) => i.key)).size).toBe(kit.items.length);
    });
});
