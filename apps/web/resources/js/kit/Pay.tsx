import { Banknote, CreditCard, Landmark, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { centre, doctorOf, methodLabel, patientOf, rand } from '@/visit/sample';
import type { Method, Visit } from '@/visit/visit';
import { Button, Choice } from './ui';

const icons = { card: CreditCard, transfer: Landmark, cash: Banknote, 'medical-aid': ShieldCheck };
const notes: Record<Method, string> = {
    card: 'Card machine or phone',
    transfer: 'To the centre’s own bank account',
    cash: 'At the front desk',
    'medical-aid': 'The centre sends the claim',
};

/** Pay one visit. The centre's name is on it because the money goes to the centre, not to the platform. */
export function Pay({ visit, methods, onPay, verb = 'Take' }: { visit: Visit; methods: Method[]; onPay: (method: Method) => void; verb?: 'Pay' | 'Take' }) {
    const [method, setMethod] = useState<Method>(methods[0]!);
    const doctor = doctorOf(visit.doctorId);
    return (
        <div>
            <div className="mb-4 flex items-end justify-between gap-3 rounded-2xl bg-k-tint p-4">
                <div><p className="font-head text-lg font-bold">{patientOf(visit.patientId).name}</p><p className="text-mute">Visit with {doctor.short}</p><p>Paid to {centre}</p></div>
                <span className="num text-3xl text-k-ink">{rand(doctor.priceCents)}</span>
            </div>
            <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label="How to pay">
                {methods.map((m) => <Choice key={m} on={method === m} onPick={() => setMethod(m)} title={methodLabel[m]} note={notes[m]} icon={icons[m]} />)}
            </div>
            <Button className="mt-4 w-full" icon={icons[method]} onClick={() => onPay(method)}>{method === 'medical-aid' ? 'Send to medical aid' : `${verb} ${rand(doctor.priceCents)}`}</Button>
        </div>
    );
}
