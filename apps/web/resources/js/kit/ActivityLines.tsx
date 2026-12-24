import type { Area } from '@bwm/design';
import { DoorOpen, UserCog, UserPlus, UserRoundCheck, UserX, type LucideIcon } from 'lucide-react';
import { IconBox } from './ui';

export interface Line { id: number; actor: string; action: string; details: Record<string, string>; at: string }

const look: Record<string, { icon: LucideIcon; area: Area; say: (d: Record<string, string>) => string }> = {
    'centre.entered': { icon: DoorOpen, area: 'centres', say: () => 'opened the centre' },
    'team.invited': { icon: UserPlus, area: 'support', say: (d) => `invited ${d.person} as ${d.roles}` },
    'team.roles': { icon: UserCog, area: 'control', say: (d) => `changed ${d.person} from ${d.before} to ${d.now}` },
    'team.stopped': { icon: UserX, area: 'store', say: (d) => `stopped the access of ${d.person}` },
    'team.returned': { icon: UserRoundCheck, area: 'money', say: (d) => `let ${d.person} back in` },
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
