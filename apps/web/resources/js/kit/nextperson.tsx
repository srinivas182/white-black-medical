import { giveWords, leftWords, measureWords, type NextOne, type NextToGive, type NextToMeasure } from '@bwm/domain/ward-ease';
import { router } from '@inertiajs/react';
import { ArrowRight, type LucideIcon } from 'lucide-react';
import type { Area } from '@bwm/design';
import { Button } from './ui';

/** One button to the next bed. It says who and where, and never that somebody is more ill. */
function NextPerson({ n, title, words, path, main, area, icon }: { n: NextOne; title: string; words: string; path: string; /** Nothing is left to do here. */ main: boolean; area: Area; icon?: LucideIcon }) {
    return (
        <section data-area={area} aria-label={title} className={`${main ? 'mb-4' : 'mt-4'} flex flex-wrap items-center gap-x-4 gap-y-3 rounded-3xl border-2 border-k p-4 sm:p-5`}>
            <div className="min-w-48 flex-1"><h2 className="text-xl break-words">{title}: {n.name}</h2><p className="break-words"><b>{n.place ?? 'No bed'}.</b> {words} {leftWords(n.left)}</p></div>
            <Button quiet={!main} icon={icon ?? ArrowRight} className="min-h-14 max-sm:w-full" onClick={() => router.visit(path)}>Go to {n.name}</Button>
        </section>
    );
}
export const NextMeasure = ({ n, main }: { n: NextToMeasure; main: boolean }) => <NextPerson n={n} title="Measure next" words={measureWords(n)} path={`/centre/stays/${n.id}/chart?measure=1`} main={main} area="support" />;
export const NextGive = ({ n, main }: { n: NextToGive; main: boolean }) => <NextPerson n={n} title="Medicines next" words={giveWords(n)} path={`/centre/stays/${n.id}/give`} main={main} area="support" />;
export const NextRound = ({ n, main }: { n: NextOne; main: boolean }) => <NextPerson n={n} title="Next on the round" words="Not seen today." path={`/centre/stays/${n.id}/round`} main={main} area="support" />;
