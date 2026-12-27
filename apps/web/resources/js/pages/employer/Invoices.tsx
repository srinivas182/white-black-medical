import type { BillRow, CompanyHome } from '@bwm/domain/employers';
import { Clock, ReceiptText, WalletCards } from 'lucide-react';
import { Bills, CompanyShell, type CompanyFrame } from '@/kit/employers';
import { money } from '@/kit/money';
import { Tiles } from '@/kit/Tiles';
import { Card } from '@/kit/ui';

export default function Invoices({ rows, numbers: n, frame }: CompanyFrame & { rows: BillRow[]; numbers: CompanyHome['numbers'] }) {
    const paid = rows.filter((r) => r.state === 'paid');
    return (
        <CompanyShell at="invoices" title="Invoices" frame={frame}>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{n.owed ? `${money(n.owed)} to pay` : 'Everything is paid'}</h2><p className="mt-1 text-lg">One invoice for each month. You pay {frame.centre} by bank transfer. The account stands on the invoice.</p></section>
            <Tiles tiles={[{ area: 'day', icon: ReceiptText, value: money(n.owed), label: 'To pay' }, { area: 'support', icon: Clock, value: money(n.late), label: 'Late' }, { area: 'money', icon: WalletCards, value: money(paid.reduce((s, r) => s + r.total, 0)), label: 'Paid' }, { area: 'centres', icon: ReceiptText, value: String(rows.length), label: 'Invoices' }]} />
            <Card title="Invoices" note="How many people, never who" className="mt-4"><Bills rows={rows} path="/employer/invoices" /></Card>
        </CompanyShell>
    );
}
