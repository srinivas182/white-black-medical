import { describe, expect, it } from 'vitest';
import { askHead, askLook, comeWords, endText, levels, nearWords, needsText, nextTap, placeText, roomHead, stepWords, waited, type AmbulanceBoard, type RoomPage } from './ambulances';

const row = (state: string, all = 1, no = 0) => ({ state, asked: { all, no } }) as AmbulanceBoard['open'][number];
const room = (x: Partial<RoomPage>): RoomPage => ({ at: '', room: true, emergency: [], open: [], mine: [], old: [], numbers: { free: 1, on: 2, done: 0, no: 0, gone: 0 }, team: null, ...x });

describe('asking for an ambulance', () => {
    it('says first who has nobody', () => {
        expect(askHead({ open: [row('asked', 2, 2), row('asked', 2, 1)], services: 2 }).text).toContain('Call another service now');
        expect(askHead({ open: [row('asked', 2, 1)], services: 2 }).title).toBe('One request waits for a yes');
        expect(askHead({ open: [row('way')], services: 2 }).title).toBe('One trip is on');
        expect(askHead({ open: [], services: 0 }).text).toContain('lets an ambulance service in');
    });
    it('never hides that somebody is late, and never shows a bare distance', () => {
        expect(comeWords({ at: '2027-01-01 10:20', minutes: 12 })).toBe('at about 10:20, in 12 min');
        expect(comeWords({ at: '2027-01-01 10:20', minutes: -70 })).toBe('should have come at 10:20, 1 h 10 min ago');
        expect(nearWords(null, null)).toBe('Place not shared');
        expect(nearWords(null, 3)).toContain('not known');
        expect(nearWords(4.2, 40)).toBe('4.2 km in a straight line, place 40 min ago');
        expect([0, 60, 4320].map(waited)).toEqual(['just now', '1 h ago', '3 days ago']);
    });
    it('goes one step after the other, and ends with a name', () => {
        const way = ['taken'];
        for (let s = nextTap.taken; s; s = nextTap[s.to]) way.push(s.to);
        expect(way).toEqual(['taken', 'way', 'there', 'left', 'arrived']);
        expect(way.every((s) => s in askLook && s in stepWords)).toBe(true);
    });
    it('names needs and places', () => {
        expect(needsText({ level: 'advanced', can: ['breathing'] })).toBe('Advanced life support. Breathing machine');
        expect(placeText({ name: 'Soweto', address: null })).toBe('Soweto');
        expect(levels.map((l) => l.key)).toEqual(['planned', 'intermediate', 'advanced']);
    });
    it('tells a control room and a crew different things', () => {
        expect(roomHead(room({ open: [{} as never] })).title).toBe('One request waits for you');
        expect(roomHead(room({})).text).toBe('1 of 2 teams that work are free.');
        expect(roomHead(room({ room: false })).title).toBe('No trip for your team');
        expect([endText({ is: 'gone', state: 'taken', why: null }), endText({ is: 'ended', state: 'off', why: 'x' }), endText({ is: 'ended', state: 'handed', why: null })]).toEqual(['Another service was faster', 'Ended by the centre. x', 'Handed over']);
    });
});
