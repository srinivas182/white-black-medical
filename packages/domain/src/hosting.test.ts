import { describe, expect, it } from 'vitest';
import { bytesWords, everyWords, limitArea, roomHead, tightest, tookWords, type RoomLimit } from './hosting';

const limit = (key: RoomLimit['key'], fits: number | null): RoomLimit => ({ key, fits, title: '', todo: '', now: 1, most: 2, share: 50, about: '' });

describe('room and cost', () => {
    it('writes sizes and times for people', () => {
        expect([0, 900, 1_572_864, 130_023_424, 3_650_722_201].map(bytesWords)).toEqual(['0 bytes', '900 bytes', '1.5 MB', '124 MB', '3.4 GB']);
        expect([200, 42_000, 120_000, 200_000].map(tookWords)).toEqual(['under 1 s', '42 s', '2 min', '3 min 20 s']);
        expect([0, 1, 5, 60].map(everyWords)).toEqual(['Once a day', 'Each minute', 'Every 5 minutes', 'Each hour']);
    });
    it('lets the lowest limit decide, and leaves out what says nothing', () => {
        expect(tightest([limit('centres', 1000), limit('jobs', 640), limit('lines', null)])?.key).toBe('jobs');
        expect(tightest([limit('lines', null)])).toBeNull();
        expect([limitArea(null, 80), limitArea(79, 80), limitArea(80, 80), limitArea(100, 80)]).toEqual(['control', 'money', 'day', 'support']);
    });
    it('says when the next cell has to be begun', () => {
        expect(roomHead({ used: 1000, fits: 1000, weeksLeft: 0, splitWeeks: 12 }).title).toBe('This cell is full');
        expect(roomHead({ used: 900, fits: 1000, weeksLeft: 10, splitWeeks: 12 }).title).toBe('Prepare the next cell now');
        expect(roomHead({ used: 999, fits: 1000, weeksLeft: 40, splitWeeks: 12 }).title).toBe('Room for about 1 more centre');
        expect(roomHead({ used: 5, fits: 1000, weeksLeft: null, splitWeeks: 12 }).text).toContain('nobody can say');
    });
});
