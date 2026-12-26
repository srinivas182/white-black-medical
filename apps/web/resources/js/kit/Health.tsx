import { say as sayIt, t } from '@bwm/domain/words';
import { healthQuestions, type Health } from '@bwm/domain/visit';

/** An empty answer is shown as empty, never as "none": the patient may just have skipped it. */
export function HealthLines({ health, mine }: { health: Health; mine?: boolean }) {
    return <dl className="grid gap-3">{(Object.keys(healthQuestions) as (keyof Health)[]).map((k) => <div key={k}><dt className="text-mute">{sayIt(healthQuestions[k].title)}</dt><dd className="font-semibold break-words whitespace-pre-line">{health[k] || (mine ? t`Left empty` : t`Left empty. Please ask.`)}</dd></div>)}</dl>;
}
