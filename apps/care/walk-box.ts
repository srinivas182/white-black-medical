import type { WalkPack } from '@bwm/domain/checks';
import { lockedBox } from './locked-box';

export type WalkTick = 'yes' | 'no' | 'none';
/** A walk that is being done. Photos are the pictures themselves, so they survive when the app is closed. */
export interface Walk { list: string; place: string; ticks: Record<string, WalkTick>; notes: Record<string, string>; photos: Record<string, string>; words: string; clear: boolean }
export type KeptWalk = Walk & { key: string; at: string; name: string; centre: string; /** Who walked. */ by: string; /** Why the server did not take it. */ no: string | null };
export interface WalkBox { pack: WalkPack | null; waiting: KeptWalk[] }

const box = lockedBox<WalkBox>('walks', { pack: null, waiting: [] }, (b) => !b.pack && !b.waiting.length);
export const readWalks = box.read;
export const writeWalks = box.write;
/** Signed out: the lists go. What was not sent yet stays locked, for the same person only. */
export const forgetWalks = async (): Promise<void> => { await box.change((b) => ({ ...b, pack: null })); await draft.write(null); };

/** The walk that is not finished, in a box of its own: it is written after every answer. */
export const draft = lockedBox<(Walk & { by: string }) | null>('walk', null, (w) => w === null);
