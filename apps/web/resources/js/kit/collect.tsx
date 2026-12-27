import { degreesWords, limitWords, noTemp, plainDegrees, warmArea, warmthWords, type Hand, type Warmth } from '@bwm/domain/collect';
import { Snowflake, Thermometer, ThermometerSun } from 'lucide-react';
import { when } from './lab';
import { Chips } from './special';
import { Field, Pill } from './ui';

export const WarmPill = ({ warmth, degrees }: { warmth: Warmth; degrees: number | null }) => <Pill area={warmArea(warmth)} icon={warmth === 'warm' ? ThermometerSun : warmth === 'cold' ? Snowflake : Thermometer}>{degrees !== null ? `${degreesWords(degrees)}${warmth === 'warm' || warmth === 'cold' ? `, ${warmthWords[warmth].toLowerCase()}` : ''}` : warmthWords[warmth]}</Pill>;

export interface WarmData { degrees: string; no_temp: string }
/** What is sent: a number that a computer reads, or the reason why there is none. */
export const warmSaid = (d: WarmData) => ({ degrees: d.no_temp ? null : (plainDegrees(d.degrees) ?? d.degrees), no_temp: d.no_temp || null });

/** What the thermometer shows, or why nobody can say. */
export function Warm({ id, data, set, error, low, high }: { id: string; data: WarmData; set: (more: Partial<WarmData>) => void; error?: string; low?: number | null; high?: number | null }) {
    return (
        <div className="grid gap-3">
            {!data.no_temp && <Field label="How warm is it in the box?" unit={limitWords(low, high) ? `degrees. It should be ${limitWords(low, high)}` : 'degrees'} htmlFor={id} error={error}><input id={id} inputMode="text" autoComplete="off" maxLength={6} placeholder="4.5" className="font-head !text-xl !font-bold sm:!w-52" value={data.degrees} onChange={(e) => set({ degrees: e.target.value })} /></Field>}
            <Chips label="No number?" options={[['', 'I have one'], ...Object.entries(noTemp)] as [string, string][]} value={data.no_temp} onPick={(k) => set({ no_temp: k })} />
        </div>
    );
}

const steps = { out: 'Packed and given away', carry: 'Given to the next person', lab: 'At the laboratory' };
/** Two names, a time and how warm it was, for each time a bag changed hands. */
export const Hands = ({ rows }: { rows: Hand[] }) => <ol className="grid gap-2.5" aria-label="Who had the bag">{rows.map((h) => <li key={h.id} className="rounded-2xl border-[1.5px] border-line p-3.5"><p className="flex flex-wrap items-center gap-2"><b className="font-head text-lg">{steps[h.step]}</b><WarmPill warmth={h.warmth} degrees={h.degrees} /></p><p className="break-words">{h.giver} gave it to <b>{h.taker}</b></p><p className="text-mute">{when(h.at)}{h.noTemp && `. ${h.noTemp}`}{limitWords(h.low, h.high) && `. Limits: ${limitWords(h.low, h.high)}`}</p></li>)}</ol>;
