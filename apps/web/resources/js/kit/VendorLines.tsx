import { money } from './money';

export interface VendorEvent { id: number; actor: string; action: string; details: Record<string, string>; at: string }
/** The steps of an order, in the log of a vendor and of a centre. */
export const orderWords = (d: Record<string, string>): Record<string, string> => ({
    'order.return_planned': `comes on ${d.day} for goods of order ${d.number}`, 'order.return_taken': `has goods of order ${d.number} back`, 'order.return_looked': `looked at goods of order ${d.number}`,
    'work.asked': `asked for work ${d.number} on ${d.machine}`, 'work.free': `does work ${d.number} on ${d.machine} free`, 'work.priced': `wrote ${d.total} for work ${d.number} on ${d.machine}`, 'work.yes': `said yes to ${d.total} for work ${d.number}`, 'work.no': `said no to the price of work ${d.number}: ${d.why}`,
    'work.refused': `said no to work ${d.number}: ${d.why}`, 'work.cancelled': `cancelled work ${d.number}`, 'work.planned': `comes for work ${d.number} on ${d.day}`, 'work.done': `finished work ${d.number} on ${d.machine}`, 'work.unsafe': `says that ${d.machine} is not safe`, 'work.away': `took ${d.machine} to the workshop`, 'work.signed': `signed the report of work ${d.number}`,
    'loan.offered': `offered a loan machine, ${d.machine}`, 'loan.yes': `takes the loan machine ${d.machine}`, 'loan.no': `ended loan ${d.number}`, 'loan.planned': `comes for loan ${d.number} on ${d.day}`, 'loan.longer': `made loan ${d.number} longer, until ${d.day}`, 'loan.out': `handed over ${d.machine}. ${d.state}`, 'loan.back': `took ${d.machine} back. ${d.state}`, 'loan.signed': `signed the state of loan ${d.number}`, 'loan.lost': `wrote down that ${d.machine} is lost`,
    'quote.asked': `asked for price ${d.number}`, 'quote.sent': `wrote price ${d.number}: ${d.total}`, 'quote.declined': `cannot make price ${d.number}: ${d.why}`, 'quote.yes': `said yes to price ${d.number}, order ${d.order}`, 'quote.no': `said no to price ${d.number}: ${d.why}`,
    'order.handed_over': `handed over order ${d.number} with the code`, 'order.not_given': `could not hand over order ${d.number}: ${d.why}`, 'order.not_here': `says that order ${d.number} is not there`, 'order.setup_planned': `comes to set up ${d.product} on ${d.day}`,
    'order.setup_done': `set up ${d.product}, certificate ${d.certificate}`, 'order.setup_unsafe': `says that ${d.product} is not safe yet`, 'order.setup_signed': `signed certificate ${d.certificate} for ${d.product}`,
    'order.accepted': `said yes to order ${d.number}, until ${d.day}`, 'order.refused': `said no to order ${d.number}: ${d.why}`, 'order.on_way': `sent order ${d.number}`, 'order.stopped': `could not deliver order ${d.number}: ${d.why}`, 'order.paid': `has the money of order ${d.number}`, 'order.not_paid': `did not find the money of order ${d.number}`,
    'order.cancelled': `cancelled order ${d.number}: ${d.why}`, 'order.said_paid': `paid order ${d.number}`, 'order.received': `received order ${d.number}`, 'order.return_asked': `asked to send something of order ${d.number} back`, 'order.return_yes': `takes goods of order ${d.number} back`, 'order.return_no': `does not take goods of order ${d.number} back`,
    'order.return_settled': `solved what came back from order ${d.number}`, 'order.return_closed': `says that order ${d.number} is solved`, 'order.return_withdrawn': `keeps the goods of order ${d.number}`, 'order.referee': `asked HQ to decide about order ${d.number}`, 'order.judged': `decided about order ${d.number}`, 'order.hq_note': `wrote about order ${d.number}: ${d.why}`, 'order.hq_branch': `moved order ${d.number} to another branch`, 'order.hq_offer': `looked for another vendor for order ${d.number}`, 'order.offer_no': `does not want another vendor for order ${d.number}`,
});
const checks: Record<string, string> = { company: 'the company number', person: 'the person', agreement: 'the agreement' };
const words = ({ action, details: d }: VendorEvent): string => ({
    'vendor.asked': 'asked to open the shop', 'vendor.changed': 'changed the company', 'vendor.checked': `checked ${checks[d.check ?? ''] ?? ''}`, 'vendor.unchecked': `took back: ${checks[d.check ?? ''] ?? ''}`, 'vendor.approve': 'opened the shop', 'vendor.refuse': 'said no to the shop', 'vendor.pause': 'closed the shop for now', 'vendor.open': 'opened the shop again',
    'licence.added': `added licence ${d.number}`, 'licence.approved': `said yes to licence ${d.number}`, 'licence.refused': `said no to licence ${d.number}`,
    'product.added': `added ${d.product}`, 'product.changed': `changed ${d.product}`, 'product.price': `changed the price of ${d.product} from ${money(Number(d.before))} to ${money(Number(d.now))}`, 'product.sent': `sent ${d.product} to be checked`, 'product.approved': `said yes to ${d.product}`, 'product.refused': `said no to ${d.product}`, 'product.off': `took ${d.product} out of the store`, 'product.on': `put ${d.product} back in the store`,
    'team.invited': `invited ${d.person}`, 'team.came': 'came in for the first time', 'team.stopped': `stopped the access of ${d.person}`,
    'used.seen': `answered that ${d.centre} has used ${d.product}`,
    'recall.started': `called back ${d.product}, ${d.batch === 'all' ? 'all batches' : `batch ${d.batch}`}`,
    'money.first': 'saved the bank account', 'money.asked': 'asked to change the bank account', 'money.agreed': 'said yes to the new bank account', 'money.stopped': 'stopped the change of the bank account', 'money.ways': 'changed how centres can pay',
    'order.passed': `${d.branch} passed on order ${d.number}: ${d.why}`, 'order.moved': `took order ${d.number} from ${d.branch}, because nobody answered`, 'order.handed': `gave order ${d.number} to ${d.branch}`,
    'crew.invited': `invited ${d.person} to the delivery app: ${d.work}`, 'delivery.planned': `planned order ${d.number} for ${d.day}, ${d.driver}`, 'delivery.cash': `took ${money(Number(d.total))} cash from ${d.person}`, 'delivery.solved': `solved order ${d.number}: ${d.why}`,
    'branch.added': `opened the branch ${d.branch}`, 'branch.changed': `changed the branch ${d.branch}`, 'branch.closed': `closed the branch ${d.branch}`, 'branch.opened': `opened the branch ${d.branch} again`, 'branch.hours': `gave branches ${d.hours} working hours to answer`, 'stock.counted': `counted ${d.product} in ${d.branch}: ${d.now} in place of ${d.before} (${d.why})`,
    'order.ordered': `ordered for ${d.total}, number ${d.number}`, ...orderWords(d),
})[action] ?? action;

export const VendorLines = ({ log }: { log: VendorEvent[] }) => (
    <ul className="grid gap-3">{log.map((l) => <li key={l.id} className="break-words"><b>{l.actor}</b> {words(l)}<span className="block text-mute">{l.at}</span></li>)}</ul>
);
