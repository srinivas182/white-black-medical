import type { Sample, Ticket } from '@bwm/domain/room';

/** Everything the page has to know. Both ways to connect tell the same. */
export interface LineEvents {
    /** Somebody is on the other side. */ other: (here: boolean) => void;
    /** Their picture and sound. */ theirs: (stream: MediaStream, picture: boolean) => void;
    /** The interpreter. Only a voice. Null: went out. */ third: (stream: MediaStream | null) => void;
    /** How the line is, every few seconds. */ sample: (s: Sample) => void;
    state: (s: 'on' | 'again' | 'closed') => void;
}
export interface Line {
    /** Send this picture. Null: none. */ send: (picture: MediaStreamTrack | null) => Promise<void>;
    /** A weak line: do not send us a picture. */ spare: (on: boolean) => void;
    leave: () => void;
}
export interface Note { kind: string; text?: string | null; from?: string; /** Which two talk in the test service. Left out: doctor and patient. */ pair?: string }
export type Pass = (note: Note | null, after: number) => Promise<{ at: number; notes: Note[] } | null>;
export type Connect = (ticket: Ticket, voice: MediaStreamTrack, picture: MediaStreamTrack | null, on: LineEvents, pass: Pass) => Promise<Line>;
export const sampleMs = 4000;
