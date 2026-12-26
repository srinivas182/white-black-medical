import { t } from '@bwm/domain/words';
import { Link, router, usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';

interface Words { lang: string; choices: { key: string; title: string }[]; test: boolean }

/** Each language in its own words, so somebody who reads no English finds it. */
export function LanguageChoice({ inside }: { inside?: boolean }) {
    const words = usePage().props.words as Words | null | undefined;
    if (!words || words.choices.length < 2) return null;
    return (
        <section aria-label={t`Language`} className={inside ? 'mt-4 rounded-3xl border-[1.5px] border-line p-4' : 'mb-6'}>
            <div className="flex flex-wrap items-center gap-2.5">
                <Languages size={22} aria-hidden className="text-k" />
                {words.choices.map((c) => <button key={c.key} type="button" lang={c.key} aria-pressed={words.lang === c.key} onClick={() => router.put('/language', { language: c.key }, { preserveScroll: true })} className={`min-h-11 rounded-2xl border-2 px-4 font-semibold ${words.lang === c.key ? 'border-k bg-k text-white' : 'border-line bg-white hover:border-k-light'}`}>{c.title}</button>)}
            </div>
            {words.lang !== 'en' && (
                <p className="mt-2.5 text-mute">
                    {words.test ? t`These words are a first try. Nobody has checked them yet, so they are only here for tests.` : t`Some words are still in English.`}{' '}
                    {inside && <Link href="/me/help" className="inline-flex min-h-11 items-center font-semibold text-ink underline underline-offset-4">{t`Is a word wrong? Tell us`}</Link>}
                </p>
            )}
        </section>
    );
}
