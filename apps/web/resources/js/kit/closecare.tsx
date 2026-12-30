import { decisionWords, type ShortDecision } from '@bwm/domain/close-care';
import { router } from '@inertiajs/react';
import { Flower2, Grid3x3, HandHeart } from 'lucide-react';
import { day } from '@/kit/money';
import { small } from '@/kit/special';
import { Button } from '@/kit/ui';

/** On top of every page about this person at the bed. Where nothing stands, it shows nothing and says nothing. */
export function DecisionNote({ d, id }: { d: ShortDecision | null; id: string }) {
    if (!d) return null;
    const w = decisionWords(d.state);
    return (
        <section role="note" data-area={w.area} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl border-2 border-k bg-white p-4"><HandHeart size={26} aria-hidden className="shrink-0 text-k" /><p className="min-w-52 flex-1 break-words"><b className="block font-head text-lg">{w.title}</b><span className="whitespace-pre-line">{d.words}</span>{d.state !== 'over' && <span className="block text-mute">Looked at again until {day(d.until)}</span>}</p><Button quiet className={small} onClick={() => router.visit(`/centre/stays/${id}/words`)}>Read all of it</Button></section>
    );
}

export const CloseButtons = ({ id, here, died = false, fresh }: { id: string; here: boolean; died?: boolean; fresh: string[] }) => <>{here && fresh.includes('hour-chart') && <Button quiet icon={Grid3x3} onClick={() => router.visit(`/centre/stays/${id}/hours`)}>By the hour</Button>}{here && fresh.includes('last-days') && <Button quiet icon={HandHeart} onClick={() => router.visit(`/centre/stays/${id}/words`)}>Wishes</Button>}{died && fresh.includes('last-days') && <Button icon={Flower2} onClick={() => router.visit(`/centre/stays/${id}/last`)}>What is still to do</Button>}</>;
