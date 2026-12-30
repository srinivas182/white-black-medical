import { usePage } from '@inertiajs/react';
import type { OwnLook } from './look';
import type { Message } from './ui';

/** The message the server sends after a step: done or stopped. */
export const useMessage = (): Message | null => (usePage().props.message as Message | null | undefined) ?? null;

export interface CentreFrame {
    centre: { name: string; package: string };
    look: OwnLook;
    /** HQ asks to look inside, or looks now. */
    support: { id: string; who: string; state: 'asked' | 'open'; areas: string[]; until: string | null; mayStop: boolean } | null;
    me: { id: string; name: string; roles: string[] };
    can: { /** Takes and lends ways of working. */ library?: boolean; /** Fills papers of the own country. */ localPapers?: boolean; /** Looks up numbers at the council. */ councils?: boolean; /** The ward at one look. */ wardLead?: boolean; /** Prints the list of a ward. */ wardPaper?: boolean; /** Tasks by the hour, and measuring on the ward. */ wardShift?: boolean; /** Sees the round and the calls. */ round?: boolean; /** What patients need and ask. */ patientDay?: boolean; /** Medicines of a stay. */ stayMedicines?: boolean; /** Cupboards of the wards. */ cupboards?: boolean; /** Scans bands and boxes on a ward. */ wardScan?: boolean; /** What is given when, and what was given. */ medicineRound?: boolean; /** Devices and labels. */ scanSetup?: boolean; /** The list of the kitchen. */ meals?: boolean; bringIn: boolean; team: boolean; activity: boolean; patients: boolean; register: boolean; bills: boolean; makeBills: boolean; diary: boolean; book: boolean; queue: boolean; online: boolean; scripts: boolean; prescribe: boolean; care: boolean; notes: boolean; income: boolean; messages: boolean; connect: boolean; package: boolean; store: boolean; reports: boolean; shares: boolean };
    /** Keys of new functions that this centre has now. */ new: string[];
    /** What waits for this person under Safety. */ safety: number;
    /** Questions of pharmacies. */ asks: number;
    /** Questions of colleagues, and answers to mine. Null: not here. */ talks: number | null;
    /** What waits on the own shelf. Null: not here. */ shelf: number | null;
    /** Machines that need somebody. Null: not here. */ machines: number | null;
    /** Patients of a care programme who are late. Null: not here. */ overdue: number | null;
    /** Work of dentist, optometrist and therapist that waits for this person. Null: not here. */ special: { counsel: number | null; births: number | null; rounds: number | null; trips: number | null; teeth: number | null; eyes: number | null; therapy: number | null };
    /** People at the machines who wait for a doctor, and urgent ones without a time. Null: not here. */ imaging: number | null;
    /** Quality of the own laboratory: late, or waits for a look. Null: not here. */ labQuality?: number | null; /** Two systems side by side in the laboratory. Null: not here. */ labTrial?: number | null;
    /** Stays that are over and have no bill. Null: not here. */ stayBills?: number | null;
    /** Emergencies whose money waits for the desk. Null: not here. */ afterCare?: number | null;
    /** Notes of mine after an operation that are not signed. Null: not here. */ theatre?: number | null;
    /** What families said and nobody has read. Null: not here. */ says?: number | null;
    /** Jobs that nobody has taken. Null: not here. */ jobs?: number | null;
    /** People who may go, and something holds them back. Null: not here. */ leaving?: number | null;
    /** Questions of people who went home. Null: not here. */ goingHome?: number | null;
    /** People before an operation of whom somebody has to read something. Null: not here. */ operations?: number | null;
    /** Patients in the emergency department now. Null: not here. */ firstHour?: number | null;
    /** Requests to an ambulance service that nobody has answered. Null: not here. */ ambulances?: number | null;
    /** Papers to sign and months to invoice for employers. Null: not here. */ employers?: number | null;
    /** Work in the own laboratory. Null: not here. */ bench: number | null;
    /** Codes that wait for this person, and claims to finish. Null: not here. */ claims: number | null;
    /** Things to do for patients today, and results that cannot wait. Null: not here. */ follow: number | null;
    /** Tasks, lessons and infections that wait for this person. Null: not here. */ quality: number | null;
    /** Somebody practises. Everything here is made up. */ practising: boolean;
    /** HQ has not checked this doctor yet. */ trying: boolean; /** For the owner, until there is an answer. */ freeUntil: string | null;
    /** Days off that wait for an answer. Null: not here. */ leaveAsks: number | null; /** People who wait for a call back. Null: not here. */ callsWait: number | null;
    /** Patients who ask for the next prescription. Null: not here. */ repeats: number | null;
    /** Visits for samples, for whoever sees no test. Null: not here, or it stands under Tests. */ collect: number | null;
    /** All that waits about results. Null: not here, then it counts under Tests. */ inbox?: number | null;
    /** Samples that are refused, lost or late. Null: not here. */ lab: number | null;
    /** Who waits for a bed, and beds to clean. Null: not here. */ beds?: number | null;
    /** What waits in Finance. Null: not here. */ finance: number | null;
    /** Statements that wait for this doctor. Null: nothing agreed here. */ myShare: number | null;
    /** Patients in the online waiting room. */ online: number;
    /** Patients who want the rest of a package back. Null: no packages here. */ owed: number | null;
}
