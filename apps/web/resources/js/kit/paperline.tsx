import { lateKinds, type LateLine } from '@bwm/domain/ward-paper';
import { at } from './calls';
import { small } from './special';
import { Button, Card, Pill } from './ui';

/** A line that was typed in later never looks like one that was written at the time. */
export function PaperLine({ l, onWrong }: { l: LateLine; onWrong?: () => void }) {
    return (
        <div className={`break-words ${l.wrong ? 'text-mute' : ''}`}><p className="flex flex-wrap items-center gap-1.5"><Pill area={l.wrong ? 'control' : l.kind === 'task' ? 'money' : l.kind === 'call' ? 'store' : 'centres'}>{l.wrong ? 'Was wrong' : lateKinds[l.kind]}</Pill><b>{at(l.at)}, {l.by}</b></p>
            {(l.task || l.words) && <p className={l.wrong ? 'line-through' : ''}>{[l.task, l.words].filter(Boolean).join('. ')}</p>}{l.wrong && <p>{l.wrong.why} ({l.wrong.by})</p>}
            <p className="text-mute">From paper, typed in by {l.typed.by}, {at(l.typed.at)}</p>{onWrong && !l.wrong && <Button quiet className={`mt-1.5 ${small}`} aria-label={`This line is wrong: ${l.task ?? l.words}`} onClick={onWrong}>This is wrong</Button>}</div>
    );
}

/** On the pages of one patient. */
export const FromPaper = ({ lines }: { lines?: LateLine[] }) => !lines?.length ? null : <Card area="day" title="From a time without network" note="Written on paper, typed in later" className="mt-4"><ol className="grid gap-3">{lines.map((l) => <li key={l.id} className="border-b border-line pb-3 last:border-0 last:pb-0"><PaperLine l={l} /></li>)}</ol></Card>;
