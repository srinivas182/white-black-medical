import { areas, ink } from '@bwm/design';
import type { ReactNode } from 'react';

/** People of our own, drawn. Nobody real, and no photo that could be taken for a customer. */
type Hair = 'long' | 'afro' | 'short' | 'wrap' | 'grey';
const skins = ['#8a5a3c', '#e2b08a', '#5f3a26', '#c58d62', '#6b4229', '#a86f48'] as const;
const dark = '#1c1410';
const sun = '#ffc53a';

function Face({ skin, hair, kind }: { skin: string; hair: string; kind: Hair }) {
    return (
        <>
            {kind === 'long' && <path d="M-27 -2c0-38 54-38 54 0v34h-54z" fill={hair} />}
            {kind === 'afro' && <circle cy="-10" r="31" fill={hair} />}
            <rect x="-9" y="14" width="18" height="22" fill={skin} /><ellipse rx="21" ry="24" fill={skin} />
            {kind === 'short' && <path d="M-22 -4c-2-30 46-30 44 0c-6-10-38-10-44 0z" fill={hair} />}
            {kind === 'wrap' && <><path d="M-24 -4c-8-44 56-44 48 0c-12-9-36-9-48 0z" fill={hair} /><circle cx="14" cy="-34" r="12" fill={hair} /></>}
            {kind === 'grey' && <path d="M-22 0c-4-32 48-32 44 0c-4-12-10-15-22-15s-18 3-22 15z" fill="#e9ebf2" />}
            {kind === 'long' && <path d="M-21 -6c2-24 40-24 42 0c-14-8-28-8-42 0z" fill={hair} />}
            <circle cx="-8" cy="1" r="2.4" fill={ink.text} /><circle cx="8" cy="1" r="2.4" fill={ink.text} />
            <path d="M-7 10q7 6 14 0" fill="none" stroke={ink.text} strokeWidth="2.4" strokeLinecap="round" />
        </>
    );
}

function Bust({ x, y, z, skin, hair = dark, kind, cloth, doctor }: { x: number; y: number; z: number; skin: string; hair?: string; kind: Hair; cloth: string; doctor?: boolean }) {
    return (
        <g transform={`translate(${x} ${y}) scale(${z})`}>
            <path d="M-52 118v-46c0-28 20-42 52-42s52 14 52 42v46z" fill={cloth} />
            <Face skin={skin} hair={hair} kind={kind} />
            {doctor && <><path d="M-52 118v-46c0-26 18-40 42-42l10 30 10-30c24 2 42 16 42 42v46h-34v-40h-36v40z" fill="#fff" /><path d="M-20 34c-4 34 12 40 20 40s24-6 20-40" fill="none" stroke={ink.text} strokeWidth="4" /><circle cy="78" r="7" fill={ink.text} /></>}
        </g>
    );
}

function Seat({ x, skin, hair = dark, kind, cloth, legs = ink.text, phone, number, next }: { x: number; skin: string; hair?: string; kind: Hair; cloth: string; legs?: string; phone?: boolean; number: string; next?: boolean }) {
    const half = next ? 62 : 26;
    return (
        <g transform={`translate(${x} 0)`}>
            <path d="M-36 96v96M36 96v96" stroke={ink.text} strokeWidth="6" strokeLinecap="round" /><rect x="-44" y="60" width="88" height="66" rx="14" fill={areas.support.ink} />
            <path d="M-30 190v-46c0-14 8-20 20-20h20c12 0 20 6 20 20v46h-20v-34h-20v34z" fill={legs} /><path d="M-34 134v-54c0-22 14-34 34-34s34 12 34 34v54z" fill={cloth} />
            <g transform="translate(0 18)"><Face skin={skin} hair={hair} kind={kind} /></g>
            {phone && <><rect x="-10" y="92" width="20" height="32" rx="4" fill={ink.text} /><rect x="-7" y="96" width="14" height="22" rx="2" fill={sun} /></>}
            <g transform="translate(0 -52)"><path d="M-9 20h18l-9 14z" fill={next ? sun : '#fff'} /><rect x={-half} y="-26" width={half * 2} height="48" rx="15" fill={next ? sun : '#fff'} /><text textAnchor="middle" y="9" className="font-head font-bold" fontSize={next ? 21 : 28} fill={ink.text}>{number}</text></g>
        </g>
    );
}

export const WaitingRoom = () => (
    <svg className="room" viewBox="0 -84 640 272" aria-hidden>
        <Seat x={74} skin={skins[0]} hair={areas.centres.base} kind="wrap" cloth={sun} phone number="3, next" next /><Seat x={196} skin={skins[1]} kind="grey" cloth={areas.setup.light} number="4" />
        <Seat x={318} skin={skins[2]} kind="afro" cloth={areas.store.light} phone number="5" /><Seat x={440} skin={skins[3]} kind="long" cloth={areas.control.light} legs={areas.centres.base} number="6" /><Seat x={562} skin={skins[4]} kind="short" cloth={areas.money.light} phone number="7" />
    </svg>
);
export const Team = () => (
    <svg className="team" viewBox="0 0 520 286" aria-hidden>
        <Bust x={120} y={110} z={1.55} skin={skins[5]} kind="long" cloth={areas.setup.light} /><Bust x={400} y={110} z={1.55} skin={skins[1]} kind="grey" cloth={areas.control.base} /><Bust x={260} y={92} z={1.8} skin={skins[4]} kind="short" cloth={areas.centres.base} doctor />
    </svg>
);
export const OnCamera = ({ children }: { children?: ReactNode }) => <div className="cam" data-area="setup"><svg viewBox="0 0 200 190" preserveAspectRatio="xMidYMax slice" aria-hidden><Bust x={100} y={66} z={1.15} skin={skins[4]} kind="long" cloth={areas.centres.base} doctor /></svg>{children}</div>;
