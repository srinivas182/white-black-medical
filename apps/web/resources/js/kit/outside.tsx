import { land } from '@bwm/domain/place';
import { talkKnown, type TalkKnown } from '@bwm/domain/talk';
import { Choice, Field } from './ui';

export interface Outside { name: string; field: string; number: string; phone: string; known: TalkKnown | '' }
export const noOutside: Outside = { name: '', field: '', number: '', phone: '', known: '' };

/** Which doctor elsewhere, and how we know that this is one. */
export function OutsideFields({ t, errors, onChange }: { t: Outside; errors: Partial<Record<keyof Outside, string>>; onChange: (k: keyof Outside, v: string) => void }) {
    const field = (k: 'name' | 'field' | 'number' | 'phone') => ({ id: `far-${k}`, autoComplete: 'off', value: t[k], onChange: (e: { target: { value: string } }) => onChange(k, e.target.value) });
    return (
        <div className="grid gap-4">
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Name of the doctor" htmlFor="far-name" error={errors.name}><input {...field('name')} maxLength={80} placeholder="Dr Zola Khoza" /></Field>
                <Field label="Field" htmlFor="far-field" error={errors.field}><input {...field('field')} maxLength={80} placeholder="Skin" /></Field>
                <Field label={`Number at the ${land().offices.council.name}`} htmlFor="far-number" error={errors.number}><input {...field('number')} maxLength={20} placeholder="MP 0123456" autoCapitalize="characters" /></Field>
                <Field label="Mobile phone of the doctor" htmlFor="far-phone" error={errors.phone}><input {...field('phone')} type="tel" maxLength={30} /></Field>
            </div>
            <fieldset><legend className="mb-1.5 font-semibold">How do you know that this is a doctor?</legend><div className="grid gap-2.5 sm:grid-cols-2">{(Object.keys(talkKnown) as TalkKnown[]).map((k) => <Choice key={k} on={t.known === k} title={talkKnown[k]} onPick={() => onChange('known', k)} />)}</div>{errors.known && <p role="alert" className="mt-1 font-semibold text-bad">{errors.known}</p>}</fieldset>
            <p className="text-mute">The doctor gets a link, and opens it with this number and a code on this phone. The number can be looked up at the <a className="inline-flex min-h-11 items-center underline underline-offset-4" href="https://www.hpcsa.co.za" target="_blank" rel="noreferrer">website of the {land().offices.council.name}</a> under iRegister.</p>
        </div>
    );
}
