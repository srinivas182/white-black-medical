import { examWords, imageArea, imageKinds, imageSays, type ImageRow } from '@bwm/domain/imaging';
import { CircleAlert, Clock, Hand } from 'lucide-react';
import { day } from './money';
import { Pill } from './ui';

export const when = (at: string) => `${day(at.slice(0, 10))}, ${at.slice(11)}`;
export const ImageStatePill = ({ r }: { r: Pick<ImageRow, 'state' | 'late'> }) => <Pill area={imageArea(r)} icon={r.state === 'stop' ? Hand : r.late ? Clock : undefined}>{imageSays(r)}</Pill>;
export const ImageWords = ({ r }: { r: ImageRow }) => <span className="block min-w-0"><b className="block font-head text-lg break-words">{r.patient}, {r.age}</b><span className="break-words">{examWords(r)} <span className="text-mute">{imageKinds[r.kind].title}</span></span>{r.urgent && <span className="mt-1 block"><Pill area="support" icon={CircleAlert}>Urgent</Pill></span>}</span>;
export function Doubts({ doubts }: { doubts: string[] }) { return <ul className="grid gap-1.5">{doubts.map((d) => <li key={d} className="flex gap-2.5"><CircleAlert size={20} aria-hidden className="mt-0.5 shrink-0" />{d}</li>)}</ul>; }
