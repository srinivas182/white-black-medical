import type { Area } from '@bwm/design';
import { BadgeCheck, BadgePercent, BadgeX, Banknote, DoorOpen, Eye, FileX2, HeartPulse, ListPlus, MailOpen, Pencil, Percent, ReceiptText, Settings, TrendingUp, Undo2, UserCog, UserPlus, UserRoundCheck, UserX, Wallet, CircleOff, type LucideIcon } from 'lucide-react';
import { IconBox } from './ui';

export interface Line { id: number; actor: string; action: string; details: Record<string, string>; at: string }

const look: Record<string, { icon: LucideIcon; area: Area; say: (d: Record<string, string>) => string }> = {
    'centre.entered': { icon: DoorOpen, area: 'centres', say: () => 'opened the centre' },
    'team.invited': { icon: UserPlus, area: 'support', say: (d) => `invited ${d.person} as ${d.roles}` },
    'team.invited_again': { icon: MailOpen, area: 'support', say: (d) => `invited ${d.person} again` },
    'team.roles': { icon: UserCog, area: 'control', say: (d) => `changed ${d.person} from ${d.before} to ${d.now}` },
    'team.stopped': { icon: UserX, area: 'store', say: (d) => `stopped the access of ${d.person}` },
    'team.returned': { icon: UserRoundCheck, area: 'money', say: (d) => `let ${d.person} back in` },
    'patient.registered': { icon: HeartPulse, area: 'store', say: (d) => `registered ${d.person}${d.not_same && d.not_same !== '0' ? ', after a warning for a double' : ''}` },
    'patient.corrected': { icon: Pencil, area: 'control', say: (d) => `corrected the ${d.what} of ${d.person}` },
    'patient.opened': { icon: Eye, area: 'centres', say: (d) => `opened the file of ${d.person}` },
    'bill.made': { icon: ReceiptText, area: 'day', say: (d) => `made bill ${d.number} of ${d.amount} for ${d.person}` },
    'bill.cancelled': { icon: FileX2, area: 'store', say: (d) => `cancelled bill ${d.number} of ${d.person} with credit note ${d.note}` },
    'bill.settings': { icon: Settings, area: 'setup', say: (d) => `changed on bills: ${d.what}` },
    'payment.received': { icon: Banknote, area: 'money', say: (d) => `wrote down ${d.amount} by ${d.way} for bill ${d.number}` },
    'payment.undone': { icon: Undo2, area: 'store', say: (d) => `undid ${d.amount} by ${d.way} on bill ${d.number}` },
    'discount.asked': { icon: BadgePercent, area: 'support', say: (d) => `asked for a discount of ${d.amount} for ${d.person}` },
    'discount.approved': { icon: BadgeCheck, area: 'money', say: (d) => `agreed to the discount that ${d.asker} asked for ${d.person}` },
    'discount.refused': { icon: BadgeX, area: 'store', say: (d) => `said no to the discount that ${d.asker} asked for ${d.person}` },
    'price.set': { icon: Wallet, area: 'money', say: (d) => `set the ${d.payer} of ${d.service}${d.person ? ` for ${d.person}` : ''} ${d.before ? `from ${d.before} ` : ''}to ${d.now}, starting ${d.from}` },
    'price.raised': { icon: TrendingUp, area: 'money', say: (d) => `changed ${d.count} prices by ${d.percent}%, starting ${d.from}` },
    'price.vat': { icon: Percent, area: 'setup', say: (d) => `set VAT to ${d.now}` },
    'price.starter': { icon: ListPlus, area: 'money', say: (d) => `added ${d.count} common services` },
    'price.service_added': { icon: ListPlus, area: 'money', say: (d) => `added the service ${d.service}` },
    'price.service_changed': { icon: Pencil, area: 'control', say: (d) => (d.service === d.now ? `changed the service ${d.service}` : `renamed ${d.service} to ${d.now}`) },
    'price.service_stopped': { icon: CircleOff, area: 'store', say: (d) => `stopped offering ${d.service}` },
    'price.service_returned': { icon: Undo2, area: 'money', say: (d) => `offers ${d.service} again` },
};

/** The log in plain sentences. */
export function ActivityLines({ lines }: { lines: Line[] }) {
    if (!lines.length) return <p>Nothing yet. Every step shows here.</p>;
    return (
        <ul className="grid gap-3.5">
            {lines.map((l) => {
                const l1 = look[l.action] ?? { icon: UserCog, area: 'setup' as const, say: () => l.action };
                return <li key={l.id} className="flex items-start gap-3"><IconBox icon={l1.icon} area={l1.area} size={36} /><span className="min-w-0"><b>{l.actor}</b> {l1.say(l.details)}<span className="block text-mute">{l.at}</span></span></li>;
            })}
        </ul>
    );
}
