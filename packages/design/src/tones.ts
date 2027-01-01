import { areas, ink } from './index';

/** Full-colour parts of the public website. HQ chooses one by name. Text on the back passes 4.5:1, checked in the tests. */
export type Tone = 'sun' | 'indigo' | 'green' | 'pink' | 'purple' | 'orange' | 'teal' | 'night' | 'white' | 'rose';
export const tones: Record<Tone, { title: string; back: string; on: string }> = {
    sun: { title: 'Yellow', back: '#ffc53a', on: ink.text },
    indigo: { title: 'Blue', back: areas.centres.base, on: '#ffffff' },
    green: { title: 'Green', back: areas.money.base, on: '#ffffff' },
    pink: { title: 'Pink', back: areas.support.base, on: '#ffffff' },
    purple: { title: 'Purple', back: areas.control.base, on: '#ffffff' },
    orange: { title: 'Orange', back: areas.store.base, on: '#ffffff' },
    teal: { title: 'Sea green', back: areas.setup.base, on: '#ffffff' },
    night: { title: 'Dark blue', back: ink.menu, on: '#ffffff' },
    white: { title: 'White', back: '#ffffff', on: ink.text },
    rose: { title: 'Light pink', back: areas.support.tint, on: ink.text },
};
