import { money } from './money';

export interface VendorEvent { id: number; actor: string; action: string; details: Record<string, string>; at: string }
const checks: Record<string, string> = { company: 'the company number', person: 'the person', agreement: 'the agreement' };
const words = ({ action, details: d }: VendorEvent): string => ({
    'vendor.asked': 'asked to open the shop', 'vendor.changed': 'changed the company', 'vendor.checked': `checked ${checks[d.check ?? ''] ?? ''}`, 'vendor.unchecked': `took back: ${checks[d.check ?? ''] ?? ''}`, 'vendor.approve': 'opened the shop', 'vendor.refuse': 'said no to the shop', 'vendor.pause': 'closed the shop for now', 'vendor.open': 'opened the shop again',
    'licence.added': `added licence ${d.number}`, 'licence.approved': `said yes to licence ${d.number}`, 'licence.refused': `said no to licence ${d.number}`,
    'product.added': `added ${d.product}`, 'product.changed': `changed ${d.product}`, 'product.price': `changed the price of ${d.product} from ${money(Number(d.before))} to ${money(Number(d.now))}`, 'product.sent': `sent ${d.product} to be checked`, 'product.approved': `said yes to ${d.product}`, 'product.refused': `said no to ${d.product}`, 'product.off': `took ${d.product} out of the store`, 'product.on': `put ${d.product} back in the store`,
    'team.invited': `invited ${d.person}`, 'team.came': 'came in for the first time', 'team.stopped': `stopped the access of ${d.person}`,
})[action] ?? action;

export const VendorLines = ({ log }: { log: VendorEvent[] }) => (
    <ul className="grid gap-3">{log.map((l) => <li key={l.id} className="break-words"><b>{l.actor}</b> {words(l)}<span className="block text-mute">{l.at}</span></li>)}</ul>
);
