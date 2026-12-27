import type { RoundAnswer, RoundPack } from '@bwm/domain/people-care';
import { packIsOver } from '@bwm/domain/people-care';
import { lockedBox } from './locked-box';

/** The home visits of one day, for a home without internet. */
export type Kept = RoundAnswer & { key: string; at: string; centre: string; /** Who tapped it. */ by: string; /** Why the server did not take it. */ no: string | null };
export interface Box { pack: RoundPack | null; waiting: Kept[] }

const box = lockedBox<Box>('round', { pack: null, waiting: [] }, (b) => !b.pack && !b.waiting.length);
/** The day is over: the list goes, what waits stays. */
export const readBox = async (): Promise<Box> => { const b = await box.read(); return b.pack && packIsOver(b.pack, new Date()) ? { ...b, pack: null } : b; };
export const writeBox = box.write;
/** Signed out: names and addresses go. What was not sent yet stays locked, for the same person only. */
export const forgetList = (): Promise<boolean> => box.change((b) => ({ ...b, pack: null }));
