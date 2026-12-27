import type { KeptTrip, TripPack } from '@bwm/domain/trips';
import { lockedBox } from './locked-box';

/** Trips that are open or not sent yet. */
export interface TripBox { /** Who works here: known after the first time with internet. */ me: { id: string; centre: TripPack['centre']; emergency: TripPack['emergency'] } | null; trips: (KeptTrip & { by: string; centre: string })[] }
const box = lockedBox<TripBox>('trips', { me: null, trips: [] }, (b) => !b.me && !b.trips.length);
export const readTrips = box.read;
export const writeTrips = box.write;
/** Signed out: what the server has goes. What was not sent yet stays locked, for the same person only. */
export const forgetTrips = (): Promise<boolean> => box.change((b) => ({ me: null, trips: b.trips.filter((t) => t.waiting.length > 0) }));
