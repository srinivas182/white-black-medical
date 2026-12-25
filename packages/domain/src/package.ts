import hours from '../online-hours.json';
import rules from '../visit-package.json';

export const { points: packagePoints, least: leastVisits, most: mostVisits } = rules;
export const { nowMinutes, silentMinutes, waitMinutes } = hours;
export const nowNames: Record<number, string> = { 30: '30 minutes', 60: '1 hour', 120: '2 hours', 240: '4 hours' };

/** unpaid: the bill is open. used: nothing left. ended: the rest was given back. */
export type PackageState = 'unpaid' | 'open' | 'used' | 'ended';
export const packageStates: Record<PackageState, string> = { unpaid: 'Not paid yet', open: 'Ready to use', used: 'All used', ended: 'Ended' };
/** Visits of one patient, paid ahead. Money in cents. */
export interface PackageLine { id: string; name: string; service: string; visits: number; left: number; price: number; /** What the patient gets back today. */ back: number; state: PackageState; bill: string; number: number; toPay: number; bought: string; asked: string | null; uses: { id: string; visit: string; day: string; person: string }[] }
export interface PackageOffer { id: string; name: string; service: string; video: boolean; visits: number; open: boolean; price: number | null; total: number | null }
interface Mine { link: string; centre: string; who: string }
export type MyPackage = PackageLine & Mine;
export type MyOffer = PackageOffer & Mine & { price: number; total: number };
/** On the page of a visit. */
export interface VisitPackage { name: string; left: number; taken: boolean; may: boolean }
/** A doctor who takes a patient this minute. */
export interface FreeNow { id: string; name: string; service: string; serviceName: string; minutes: number; price: number }
/** The own state of a doctor. silent: nobody worked on the screen, so nobody is shown. */
export interface MyNow { until: string; silent: boolean; service: string }

/** "4 of 5 visits left" */
export const leftWords = (p: { left: number; visits: number }): string => `${p.left} of ${p.visits} visits left`;
