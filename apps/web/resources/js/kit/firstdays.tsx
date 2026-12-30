import { router, usePage } from '@inertiajs/react';
import { Rocket } from 'lucide-react';
import { Button } from './ui';

/** The way to the first days. Only where they are given out. */
export function FirstDaysButton({ to, className }: { to: 'theatre' | 'emergency'; className?: string }) {
    const frame = usePage<{ can?: { firstDays?: boolean }; new?: string[] }>().props;
    return frame.can?.firstDays && frame.new?.includes('first-days') ? <Button quiet icon={Rocket} className={className} onClick={() => router.visit(`/centre/first-days/${to}`)}>First days</Button> : null;
}
