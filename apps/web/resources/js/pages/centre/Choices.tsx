import { differs, type Choice } from '@bwm/domain/lessons';
import { router } from '@inertiajs/react';
import { ArrowLeft, Building2, Check, Shuffle, SlidersHorizontal } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { ChoiceCard } from '@/kit/lessons';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card } from '@/kit/ui';

export default function Choices({ choices: all, ...frame }: CentreFrame & { choices: Choice[] }) {
    const shown = all.filter((c) => c.values.length > 0);
    const other = shown.filter(differs).length;
    return (
        <CentreShell at="library" title="How others set it" frame={frame}>
            <Button quiet icon={ArrowLeft} className="mb-3" onClick={() => router.visit('/centre/library')}>Library</Button>
            <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{shown.length ? (other ? `${other} of your ${all.length} settings ${other === 1 ? 'is' : 'are'} different` : 'You are set like most others') : 'Too few centres to compare yet'}</h2><p className="mt-1 max-w-[62ch] text-lg">Centres with the same package as you. What many choose is not always best for you.</p></section>
            <Tiles tiles={[{ area: 'centres', icon: SlidersHorizontal, value: String(all.length), label: 'Settings' }, { area: 'money', icon: Check, value: String(shown.filter((c) => c.own !== null && !differs(c)).length), label: 'Like most others' }, { area: 'day', icon: Shuffle, value: String(other), label: 'Different with you' }, { area: 'support', icon: Building2, value: String(Math.max(0, ...shown.map((c) => c.values.reduce((n, v) => n + v.centres, 0)))), label: 'Centres counted', note: 'last night' }]} />
            <Card area="centres" title="Setting by setting" note="Only groups of five centres or more. Nothing changes by itself" className="mt-4"><ul className="grid items-start gap-3 lg:grid-cols-2">{all.map((c) => <ChoiceCard key={c.key} c={c} />)}</ul></Card>
        </CentreShell>
    );
}
