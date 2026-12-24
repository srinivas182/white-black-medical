import type { Method, Visit } from './visit';

/** Made-up people and numbers for the test screens. Nobody here is real. */

export const centre = 'Sunrise Medical Centre';
/** The test day stands still, so every tester sees the same waiting times. */
export const now = '10:20';
export const today = 'Tuesday 12 January';

export interface Patient { id: string; name: string; age: number; cover: string; allergies: string; medicines: string[] }
export interface Doctor { id: string; name: string; short: string; kind: string; priceCents: number; times: string[]; types: ('centre' | 'video')[] }

export const patients: Patient[] = [
    { id: 'p1', name: 'Lerato Khumalo', age: 34, cover: 'Medical aid', allergies: 'Penicillin', medicines: ['Amlodipine 5 mg, one each morning'] },
    { id: 'p2', name: 'Johan Botha', age: 58, cover: 'Pays himself', allergies: 'None known', medicines: ['Metformin 500 mg, twice a day'] },
    { id: 'p3', name: 'Ayesha Naidoo', age: 27, cover: 'Medical aid', allergies: 'None known', medicines: [] },
    { id: 'p4', name: 'Sipho Dlamini', age: 41, cover: 'Pays himself', allergies: 'Peanuts', medicines: [] },
    { id: 'p5', name: 'Grace Molefe', age: 66, cover: 'Medical aid', allergies: 'None known', medicines: ['Simvastatin 20 mg, at night'] },
    { id: 'p6', name: 'Liam Jacobs', age: 8, cover: 'Medical aid', allergies: 'None known', medicines: [] },
    { id: 'p7', name: 'Zanele Mthembu', age: 45, cover: 'Pays herself', allergies: 'Aspirin', medicines: [] },
    { id: 'p8', name: 'Peter Adams', age: 52, cover: 'Medical aid', allergies: 'None known', medicines: [] },
];

export const doctors: Doctor[] = [
    { id: 'd1', name: 'Dr Naledi Mokoena', short: 'Dr Mokoena', kind: 'Family doctor', priceCents: 52000, times: ['10:40', '11:20', '12:00', '14:20'], types: ['centre', 'video'] },
    { id: 'd2', name: 'Dr Pieter van Wyk', short: 'Dr van Wyk', kind: 'Family doctor', priceCents: 49000, times: ['11:00', '11:40', '15:00'], types: ['centre'] },
    { id: 'd3', name: 'Dr Aisha Patel', short: 'Dr Patel', kind: 'Children’s doctor', priceCents: 78000, times: ['11:20', '13:40', '15:20'], types: ['centre', 'video'] },
];

export const patientOf = (id: string): Patient => patients.find((p) => p.id === id) ?? patients[0]!;
export const doctorOf = (id: string): Doctor => doctors.find((d) => d.id === id) ?? doctors[0]!;
export const rand = (cents: number): string => `R${(cents / 100).toLocaleString('en-ZA', { maximumFractionDigits: 0 }).replace(/\u00a0|,/g, ' ')}`;
export const methodLabel: Record<Method, string> = { card: 'Card', transfer: 'Bank transfer', cash: 'Cash', 'medical-aid': 'Medical aid' };

const v = (id: string, patientId: string, doctorId: string, time: string, reason: string, rest: Partial<Visit>): Visit => ({
    id, patientId, doctorId, time, reason, type: 'centre', stage: 'booked', ...rest,
});
const vitals = (upper: number, lower: number, pulse: number, temperature: number, oxygen: number) => ({ upper, lower, pulse, temperature, oxygen });

export const firstVisits: Visit[] = [
    v('v1', 'p8', 'd1', '08:40', 'Repeat script', { stage: 'done', arrivedAt: '08:31', vitals: vitals(131, 84, 74, 36.6, 97), note: 'Doing well.', paidBy: 'medical-aid' }),
    v('v2', 'p7', 'd2', '09:00', 'Sore throat', { stage: 'done', arrivedAt: '08:52', vitals: vitals(118, 76, 80, 37.4, 98), note: 'Sore throat, no fever.', paidBy: 'cash' }),
    v('v3', 'p5', 'd1', '09:20', 'Heart medicine check', { stage: 'to-pay', arrivedAt: '09:12', vitals: vitals(138, 86, 70, 36.5, 96), note: 'Keep the same medicine.' }),
    v('v4', 'p2', 'd1', '09:40', 'Sugar check', { stage: 'ready', arrivedAt: '09:36', vitals: vitals(142, 90, 82, 36.7, 97) }),
    v('v5', 'p6', 'd3', '10:00', 'Ear pain', { stage: 'arrived', arrivedAt: '09:55' }),
    v('v6', 'p4', 'd2', '10:20', 'Back pain', { stage: 'arrived', arrivedAt: '10:08' }),
    v('v7', 'p3', 'd1', '10:20', 'Headaches', { stage: 'booked' }),
];

/** Earlier visits of the patient we follow, from different centres. */
export const history = [
    { date: '2 December', doctor: 'Dr Naledi Mokoena', place: centre, title: 'Blood pressure check', kind: 'Visit' },
    { date: '2 December', doctor: 'Dr Naledi Mokoena', place: centre, title: 'Amlodipine 5 mg', kind: 'Medicine' },
    { date: '18 November', doctor: 'Dr Themba Zulu', place: 'Riverside Family Practice', title: 'Blood test: iron and sugar', kind: 'Result' },
    { date: '3 October', doctor: 'Dr Themba Zulu', place: 'Riverside Family Practice', title: 'Chest infection', kind: 'Visit' },
    { date: '14 August', doctor: 'Dr Aisha Patel', place: 'Video visit', title: 'Skin rash', kind: 'Visit' },
];
export const pressure = { labels: ['Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan'], upper: [148, 145, 141, 137, 133, 129], lower: [95, 93, 91, 88, 86, 83] };

export const week = {
    days: ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
    wait: [31, 27, 29, 22, 19, 16],
    visits: [58, 64, 61, 67, 72, 38],
    /** Rand collected per day, by way of paying. */
    card: [9800, 11200, 10400, 12100, 13300, 8200],
    transfer: [2100, 2600, 2300, 3100, 3400, 1500],
    cash: [3100, 3000, 2600, 2700, 3000, 3600],
    aid: [14600, 15800, 15100, 16900, 17800, 5600],
    doctors: [
        { name: 'Dr Mokoena', visits: 142, wait: 21, rating: 4.8, money: 73840 },
        { name: 'Dr van Wyk', visits: 118, wait: 26, rating: 4.6, money: 57820 },
        { name: 'Dr Patel', visits: 100, wait: 24, rating: 4.9, money: 52140 },
    ],
};
export const hours = { labels: ['08', '09', '10', '11', '12', '13', '14', '15', '16'], people: [6, 9, 11, 8, 6, 3, 7, 8, 4] };
