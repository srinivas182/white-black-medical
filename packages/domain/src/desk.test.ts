import { expect, test } from 'vitest';
import { cardErrors, codeError, deskQueue, deskRows, finished, toSend, type Kept, type Pack, type Tap } from './desk';

const pack: Pack = {
    v: 1, person: { id: 'me', name: 'Busi' }, centre: { name: 'Sunrise', address: null }, now: '2027-05-03T08:00:00Z', day: '2027-05-03', until: '2027-05-03T21:59:59Z', zone: 'Africa/Johannesburg', cash: true, bookings: 2, people: [{ id: 'd', name: 'Dr A' }], services: [{ id: 's', name: 'Visit', prices: { '': 52_000, d: 60_000 } }],
    visits: [{ id: 'v1', patient: 'Sipho', file: 1, at: '10:00', person: 'Dr A', personId: 'd', service: 'Visit', serviceId: 's', state: 'booked', number: null, walkIn: false, online: false, came: null, urgency: 'normal', billed: false }, { id: 'v2', patient: 'Lerato', file: 2, at: '10:15', person: 'Dr A', personId: 'd', service: 'Visit', serviceId: 's', state: 'inside', number: 4, walkIn: false, online: false, came: '2027-05-03T07:50:00Z', urgency: 'normal', billed: false }],
};
const who = { first: 'Nomsa', last: 'Dlamini', birth: '1984-06-09', sex: 'female', phone: '', file: '' };
const kept = (seq: number, tap: Record<string, unknown>, answer: Kept['answer'] = null): Kept => ({ tap: { key: `k${seq}`, seq, at: `2027-05-03T08:0${seq}:00Z`, ...tap } as unknown as Tap, answer });
const walkin = { kind: 'walkin', who, service: 's', person: '', urgency: 'normal', because: '', label: 'KX-1' };

test('shows what was tapped on top of the list', () => {
    const rows = deskRows(pack, [kept(2, { kind: 'arrive', on: 'v1' }), kept(1, walkin), kept(3, { kind: 'arrive', on: 'v2' }), kept(4, { kind: 'inside', on: 'k1' })]);
    expect(rows.map((r) => [r.patient, r.state, r.waits])).toEqual([['Sipho', 'arrived', true], ['Lerato', 'inside', true], ['Nomsa Dlamini', 'inside', true]]);
    expect(deskQueue(rows).map((r) => r.patient)).toEqual(['Sipho']);
});

test('nobody stands there twice when the server has the walk-in', () => {
    const now: Pack = { ...pack, now: '2027-05-03T09:00:00Z', visits: [...pack.visits, { ...pack.visits[0]!, id: 'v3', patient: 'Nomsa Dlamini', state: 'arrived' }] };
    const list = [kept(1, walkin, { state: 'done', text: '', visit: 'v3', now: '2027-05-03T08:59:00Z' }), kept(2, { kind: 'inside', on: 'k1' })];
    expect(deskRows(now, list).filter((r) => r.patient === 'Nomsa Dlamini').map((r) => r.state)).toEqual(['inside']);
    // It stays until what hangs on it is sent too.
    expect(finished(list, now)).toEqual([]);
    expect(finished([list[0]!], now)).toHaveLength(1);
    expect(finished([list[0]!], pack)).toEqual([]);
});

test('waits with what hangs on an open question', () => {
    const list = [kept(1, walkin, { state: 'doubles', list: [] }), kept(2, { kind: 'cash', on: 'k1' }), kept(3, { kind: 'arrive', on: 'v1' }), kept(4, { kind: 'done', on: 'k1' })];
    expect(toSend(list).map((k) => k.tap.key)).toEqual(['k3']);
});

test('urgent first, then who came first', () => {
    const rows = deskRows(pack, [kept(1, { kind: 'arrive', on: 'v1' }), kept(2, walkin), kept(3, { ...walkin, urgency: 'now', label: 'KX-2' })]);
    expect(deskQueue(rows).map((r) => r.label)).toEqual(['KX-2', '', 'KX-1']);
});

test('checks a card and a code', () => {
    expect(cardErrors(who, '2027-05-03')).toEqual({});
    expect(Object.keys(cardErrors({ first: '', last: '1', birth: '2028-01-01', sex: '', phone: '12', file: 'x' }, '2027-05-03'))).toEqual(['first', 'last', 'birth', 'sex', 'phone', 'file']);
    expect([codeError('1234'), codeError('12345678'), codeError('aaaaaaaaa')].every((x) => x !== null)).toBe(true);
    expect(codeError('mango-lorry-7')).toBeNull();
});
