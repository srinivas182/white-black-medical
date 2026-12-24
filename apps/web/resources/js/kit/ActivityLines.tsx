import type { Area } from '@bwm/design';
import { BadgeCheck, BadgePercent, BadgeX, Banknote, CalendarCheck, CalendarClock, CalendarPlus, CalendarX, Clock, DoorClosed, DoorOpen, Globe, Landmark, Package, Vault, Eye, FileX2, HeartPulse, ListPlus, MailOpen, MessageSquareOff, Monitor, Siren, Pencil, Plug, PlugZap, Send, Percent, ReceiptText, Settings, TrendingUp, Undo2, UserCog, UserPlus, UserRoundCheck, UserX, Wallet, CircleOff, type LucideIcon } from 'lucide-react';
import { IconBox } from './ui';

export interface Line { id: number; actor: string; action: string; details: Record<string, string>; at: string }

const look: Record<string, { icon: LucideIcon; area: Area; say: (d: Record<string, string>) => string }> = {
    'centre.entered': { icon: DoorOpen, area: 'centres', say: () => 'opened the centre' },
    'team.invited': { icon: UserPlus, area: 'support', say: (d) => `invited ${d.person} as ${d.roles}` },
    'team.invited_again': { icon: MailOpen, area: 'support', say: (d) => `invited ${d.person} again` },
    'team.roles': { icon: UserCog, area: 'control', say: (d) => `changed ${d.person} from ${d.before} to ${d.now}` },
    'team.stopped': { icon: UserX, area: 'store', say: (d) => `stopped the access of ${d.person}` },
    'team.returned': { icon: UserRoundCheck, area: 'money', say: (d) => `let ${d.person} back in` },
    'connection.saved': { icon: Plug, area: 'setup', say: (d) => `connected ${d.service}` },
    'connection.works': { icon: PlugZap, area: 'money', say: (d) => `tested ${d.service}, and it works` },
    'connection.fails': { icon: PlugZap, area: 'store', say: (d) => `tested ${d.service}, and it does not work` },
    'connection.on': { icon: Plug, area: 'money', say: (d) => `turned ${d.service} on` },
    'connection.off': { icon: Plug, area: 'control', say: (d) => `turned ${d.service} off` },
    'bill.sent': { icon: Send, area: 'support', say: (d) => `sent bill ${d.number} to ${d.person}` },
    'patient.stopped_messages': { icon: MessageSquareOff, area: 'control', say: () => 'wrote STOP and gets no more messages' },
    'visit.booked': { icon: CalendarPlus, area: 'control', say: (d) => `booked ${d.person} for ${d.day} at ${d.time}` },
    'patient.registered_online': { icon: HeartPulse, area: 'store', say: (d) => `made a file for ${d.person}` },
    'patient.checked': { icon: BadgeCheck, area: 'money', say: (d) => `checked who ${d.person} is` },
    'patient.joined': { icon: BadgeCheck, area: 'support', say: (d) => `put file ${d.number} into file ${d.into} of ${d.person}` },
    'patient.code': { icon: Globe, area: 'centres', say: (d) => `made a code for the app of ${d.person}` },
    'patient.app_ended': { icon: Globe, area: 'store', say: (d) => `took the file of ${d.person} out of the app` },
    'patient.form_read': { icon: Eye, area: 'centres', say: (d) => `read what ${d.person} wrote before the visit` },
    'booking.opened': { icon: Globe, area: 'money', say: () => 'opened online booking' },
    'booking.closed': { icon: Globe, area: 'store', say: () => 'closed online booking' },
    'booking.changed': { icon: Globe, area: 'setup', say: () => 'changed online booking' },
    'queue.walk_in': { icon: ListPlus, area: 'support', say: (d) => `took in ${d.person} without an appointment, number ${d.number}` },
    'queue.urgency': { icon: Siren, area: 'store', say: (d) => `set ${d.person} from "${d.before}" to "${d.now}"${d.why ? `: ${d.why}` : ''}` },
    'queue.screen': { icon: Monitor, area: 'setup', say: (d) => `connected the screen ${d.name}` },
    'queue.screen_ended': { icon: Monitor, area: 'control', say: (d) => `took off the screen ${d.name}` },
    'visit.moved': { icon: CalendarClock, area: 'control', say: (d) => `moved ${d.person} from ${d.before} to ${d.day} at ${d.time}: ${d.why}` },
    'visit.cancelled': { icon: CalendarX, area: 'store', say: (d) => `cancelled ${d.person} on ${d.day} at ${d.time}: ${d.why}` },
    'visit.offered': { icon: Send, area: 'support', say: (d) => `offered ${d.person} the free time ${d.day} at ${d.time}` },
    'visit.arrived': { icon: DoorOpen, area: 'centres', say: (d) => `saw ${d.person} arrive for ${d.time}` },
    'visit.inside': { icon: UserRoundCheck, area: 'support', say: (d) => `brought ${d.person} in` },
    'visit.done': { icon: CalendarCheck, area: 'money', say: (d) => `finished the visit of ${d.person}` },
    'visit.missed': { icon: CalendarX, area: 'store', say: (d) => `noted that ${d.person} did not come at ${d.time}` },
    'visit.booked_again': { icon: CalendarPlus, area: 'control', say: (d) => `took back a step for ${d.person}` },
    'drawer.started': { icon: Vault, area: 'money', say: (d) => `started a drawer with ${d.amount}` },
    'drawer.in': { icon: Vault, area: 'money', say: (d) => `put ${d.amount} into the drawer: ${d.why}` },
    'drawer.out': { icon: Vault, area: 'day', say: (d) => `took ${d.amount} out of the drawer: ${d.why}` },
    'drawer.right': { icon: Vault, area: 'money', say: (d) => `counted the drawer of ${d.person}: ${d.amount}, right` },
    'drawer.differs': { icon: Vault, area: 'store', say: (d) => `counted the drawer of ${d.person}: ${d.amount}, ${d.difference}` },
    'drawer.explained': { icon: Vault, area: 'day', say: (d) => `explained ${d.difference} in the drawer of ${d.person}: ${d.why}` },
    'drawer.agreed': { icon: Vault, area: 'support', say: (d) => `said yes to the drawer of ${d.person}, ${d.difference}` },
    'drawer.again': { icon: Vault, area: 'store', say: (d) => `sent the drawer of ${d.person} back: ${d.why}` },
    'diary.hours': { icon: Clock, area: 'control', say: (d) => `set the working hours of ${d.person}` },
    'diary.away': { icon: CalendarX, area: 'day', say: (d) => `noted ${d.person} away from ${d.from} to ${d.to}` },
    'diary.back': { icon: CalendarCheck, area: 'money', say: (d) => `took back days away of ${d.person}` },
    'diary.room': { icon: DoorOpen, area: 'centres', say: (d) => `added ${d.room}` },
    'diary.room_closed': { icon: DoorClosed, area: 'control', say: (d) => `took off ${d.room}` },
    'patient.registered': { icon: HeartPulse, area: 'store', say: (d) => `registered ${d.person}${d.not_same && d.not_same !== '0' ? ', after a warning for a double' : ''}` },
    'patient.corrected': { icon: Pencil, area: 'control', say: (d) => `corrected the ${d.what} of ${d.person}` },
    'patient.opened': { icon: Eye, area: 'centres', say: (d) => `opened the file of ${d.person}` },
    'bill.made': { icon: ReceiptText, area: 'day', say: (d) => `made bill ${d.number} of ${d.amount} for ${d.person}` },
    'bill.cancelled': { icon: FileX2, area: 'store', say: (d) => `cancelled bill ${d.number} of ${d.person} with credit note ${d.note}` },
    'bill.settings': { icon: Settings, area: 'setup', say: (d) => `changed on bills: ${d.what}` },
    'money.change_asked': { icon: Landmark, area: 'store', say: (d) => `asked to change ${d.what}` },
    'money.change_agreed': { icon: Landmark, area: 'support', say: (d) => `said yes to changing ${d.what}` },
    'money.change_stopped': { icon: Landmark, area: 'store', say: (d) => `stopped the change of ${d.what}` },
    'money.change_done': { icon: Landmark, area: 'money', say: (d) => `started the change of ${d.what}` },
    'package.bought': { icon: Package, area: 'money', say: (d) => `bought ${d.what}` },
    'package.stopped': { icon: Package, area: 'control', say: (d) => `stopped ${d.what}, open until ${d.until}` },
    'package.wished': { icon: Package, area: 'day', say: (d) => `asked for ${d.what}` },
    'package.account': { icon: Package, area: 'setup', say: () => 'changed what stands on invoices to this centre' },
    'payment.received': { icon: Banknote, area: 'money', say: (d) => `wrote down ${d.amount} by ${d.way} for bill ${d.number}` },
    'payment.online': { icon: Globe, area: 'money', say: (d) => `received ${d.amount} online for bill ${d.number}` },
    'payment.online_back': { icon: Undo2, area: 'store', say: (d) => `gave ${d.amount} back online for bill ${d.number}` },
    'refund.asked': { icon: Undo2, area: 'day', say: (d) => `asked to give ${d.amount} back for bill ${d.number}: ${d.why}` },
    'refund.yes': { icon: Undo2, area: 'support', say: (d) => `said yes to giving ${d.amount} back for bill ${d.number}` },
    'refund.no': { icon: Undo2, area: 'store', say: (d) => `said no to giving ${d.amount} back for bill ${d.number}` },
    'refund.failed': { icon: Undo2, area: 'store', say: (d) => `could not give ${d.amount} back for bill ${d.number}: ${d.why}` },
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
