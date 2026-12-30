import type { BillState, PayWay, RefundState } from '@bwm/domain/bill';

export interface BillFile {
    id: string; number: number; day: string; patient: string; patientId: string; total: number; open: number; state: BillState; payer: string; vat: number; discount: number;
    details: { centre: string; address: string | null; vatNumber: string | null; bank: string | null; patient: string; file: number; billTo: string; medicalAid: { scheme: string; member: string; dependant: string } | null; doctor: string | null; discountReason: string; madeBy: string; approvedBy: string | null; reason?: string };
    lines: { id: number; name: string; quantity: number; price: number; discount: number; amount: number; vatKind: string; vatRate: number; vat: number }[];
    payments: { id: string; number: number; way: PayWay; amount: number; day: string; by: string; note: string | null; undone: boolean; undoes: boolean; /** Null: not a local way to pay. */ local: { title: string; code: string } | null }[];
    online: { possible: boolean; waits: boolean; back: Record<string, { id: string; left: number }>; refunds: { id: string; amount: number; reason: string; state: RefundState; note: string | null }[] };
    creditNote: { id: string; number: number; reason: string; amount: number; /** Takes the whole bill back. */ whole: boolean } | null;
    /** Visits paid ahead with this bill. */ package: string | null;
    corrects: { id: string; number: number } | null;
}
