import { describe, expect, it } from 'vitest';
import { films } from './films';
import { findHelp } from './help';
import { articles, courses, myCourses, nextStep, parts, teachHead, type TeachPage, type TeachReportPage } from './teach';

const page = (more: Partial<TeachPage> = {}): TeachPage => ({ courses: { order: ['pick', 'read'], take: ['who'] }, steps: {}, articles: [], manages: false, practising: false, team: [], champion: null, asked: null, colleagues: [], news: [], ...more });

describe('lessons', () => {
    it('has short steps, each with one right answer and a reason', () => {
        for (const s of courses.flatMap((c) => c.steps)) {
            expect(s.minutes).toBeLessThanOrEqual(3);
            expect(s.answers).toHaveLength(3);
            expect(s.answers[s.right]).toBeTruthy();
            expect(s.words.join(' ').split(' ').length).toBeLessThan(60);
            if (s.film) expect(films.map((f) => f.key)).toContain(s.film);
        }
        expect(new Set(courses.flatMap((c) => c.steps.map((s) => `${c.key}.${s.key}`))).size).toBe(13);
    });
    it('does not have the right answer always at the same place', () => {
        for (const n of [0, 1, 2]) expect(courses.flatMap((c) => c.steps).filter((s) => s.right === n).length).toBeGreaterThan(2);
    });
    it('goes on with what was begun, and a changed step is new again', () => {
        const day = '2027-09-08';
        expect(nextStep(myCourses(page()))?.id).toBe('order.pick');
        expect(nextStep(myCourses(page({ steps: { 'take.who': { day, old: false } } })))?.id).toBe('order.pick');
        expect(nextStep(myCourses(page({ steps: { 'order.pick': { day, old: false } } })))?.id).toBe('order.read');
        const all = { 'order.pick': { day, old: true }, 'order.read': { day, old: false }, 'take.who': { day, old: false } };
        expect(nextStep(myCourses(page({ steps: all })))?.id).toBe('order.pick');
        expect(nextStep(myCourses(page({ steps: { ...all, 'order.pick': { day, old: false } } })))).toBeNull();
    });
});

describe('answers', () => {
    it('has three lines at the most, and a page', () => {
        for (const a of articles) {
            expect(a.steps.length, a.key).toBeLessThanOrEqual(3);
            expect(a.where).toMatch(/^\/centre\//);
        }
    });
    it('is found by the words that people use', () => {
        const first = (typed: string) => findHelp(articles.map((a) => ({ question: a.title, answer: a.steps.join(' ').replaceAll('**', ''), words: a.words })), typed)[0]?.question;
        expect(first('holiday')).toBe('Somebody reads for me');
        expect(first('courier')).toBe('Send samples to another laboratory');
        expect(first('usual tests')).toBe('Keep tests that I often order together');
        expect(first('compare old system')).toBe('Leave our old laboratory system');
    });
    it('splits words and buttons', () => {
        expect(parts('Tap **Read**, then look.')).toEqual([{ text: 'Tap ', button: false }, { text: 'Read', button: true }, { text: ', then look.', button: false }]);
    });
});

describe('HQ', () => {
    it('says who to call first', () => {
        const p: TeachReportPage = { counted: '2027-09-08 05:05', numbers: { centres: 9, trained: 4, begun: 3, champions: 2, withChampion: 2 }, courses: [], leastCentres: 5, calls: [], callsMore: 0, answers: [], enoughVotes: 10, leastPeople: 5, leastPlaces: 3, wishes: [], champions: [], news: [] };
        expect(teachHead({ ...p, counted: null }).title).toBe('Nothing was counted yet');
        expect(teachHead(p).text).toBe('4 of 9 centres know how it works.');
        expect(teachHead({ ...p, answers: [{ key: 'read-all', votes: 20, yes: 40 }] }).text).toContain('Read all my results');
        expect(teachHead({ ...p, calls: [{ id: '1', name: 'A', reach: 'none', needs: ['no_path'], champion: null }] }).title).toBe('Call 1 centre first');
    });
});
