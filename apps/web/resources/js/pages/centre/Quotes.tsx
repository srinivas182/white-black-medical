import type { CentreQuotes } from '@bwm/domain/quotes';
import { router } from '@inertiajs/react';
import { ArrowLeft, Check, Hourglass, MailOpen, PiggyBank, Plus } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { List } from '@/kit/List';
import { day, money } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Pill } from '@/kit/ui';

export default function Quotes({ numbers: n, asked, ...frame }: CentreFrame & CentreQuotes) {
    const open = asked.find((a) => a.open);
    return (
        <CentreShell at="store" title="Prices for you" frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/store')}>Store</Button></div>
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{n.read > 0 ? `${n.read} ${n.read === 1 ? 'price waits' : 'prices wait'} for you` : 'Ask for your own price'}</h2><p className="mt-1 text-lg">Good for large orders and machines. Ask up to three vendors at once. We take no part of the price.</p></div>
                <Button quiet={!!open} icon={Plus} className="min-h-14 max-sm:w-full" onClick={() => router.visit('/centre/quotes/new')}>Ask for a price</Button>
                {open && <Button icon={MailOpen} className="min-h-14 max-sm:w-full" onClick={() => router.visit(`/centre/quotes/${open.ask}`)}>Compare now</Button>}
            </section>
            <Tiles tiles={[{ area: 'day', icon: Hourglass, value: String(n.wait), label: 'Vendors still write' }, { area: 'store', icon: MailOpen, value: String(n.read), label: 'To decide' }, { area: 'money', icon: Check, value: String(n.yes), label: 'You said yes' }, { area: 'centres', icon: PiggyBank, value: money(n.saved), label: 'Under the store price', note: 'In all that you took' }]} />
            <Card title="What you asked" className="mt-4"><List rows={asked} id={(a) => a.ask} caption="What you asked" empty="You have not asked yet." columns={[
                { title: 'What', cell: (a) => <span><b className="font-head text-lg break-words">{a.need}</b><span className="block text-mute">{a.at}</span></span> }, { title: 'Who', cell: (a) => <span className="break-words">{a.vendors.join(', ')}</span> },
                { title: 'State', cell: (a) => <Pill area={a.yes ? 'money' : a.open ? 'store' : 'day'}>{a.yes ? 'You said yes' : `${a.answers} of ${a.vendors.length} answered`}</Pill> }, { title: 'Best price', cell: (a) => (a.best === null ? <span className="text-mute">None yet</span> : <span><b className="num">{money(a.best)}</b>{a.until && !a.yes && <span className="block text-mute">Until {day(a.until)}</span>}</span>) },
                { title: '', right: true, cell: (a) => <Button quiet className="!min-h-11" aria-label={`Open: ${a.need}`} onClick={() => router.visit(`/centre/quotes/${a.ask}`)}>Open</Button> },
            ]} /></Card>
        </CentreShell>
    );
}
