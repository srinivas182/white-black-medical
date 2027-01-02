import { areas, type Area } from '@bwm/design';
import { sitePage, sitePairs, sitePlan, siteTone, siteTotal, siteWord, type SiteContent, type SiteExtra, type SiteNews, type SitePackage } from '@bwm/domain/website';
import { photos } from '@bwm/domain/photos';
import { ArrowRight, BedDouble, Building2, CalendarDays, Check, FileHeart, FlaskConical, Hospital, Landmark, Minus, Package, Plus, Sparkles, Stethoscope, UserRound, Users, Video, Wallet, WifiOff, type LucideIcon } from 'lucide-react';
import { useId, useState, type ReactNode } from 'react';
import { money } from '@/kit/money';
import { SiteFoot, SiteFrame, SiteNav } from './Frame';
import { NewsCard } from './News';
import { OnCamera, Team, WaitingRoom } from './people';

export interface SiteProps { /** Key of the page. */ page: string; news: SiteNews[]; content: SiteContent; packages: SitePackage[]; extras: SiteExtra[]; /** What a vendor pays each month. */ vendor: { shop: number; branch: number }; /** Somebody is signed in. */ inside?: boolean; /** In the editor nothing leads away. */ still?: boolean }

const jobs: LucideIcon[] = [CalendarDays, Users, Stethoscope, Video, FlaskConical, BedDouble, Wallet, FileHeart];
const endTones: Area[] = ['day', 'centres', 'money', 'control', 'support', 'setup', 'day', 'centres'];
const leaf = 'M0 -52 C 28.9 -62 41.25 -92 41.25 -112 C 41.25 -140 22.7 -156 0 -156 C -22.7 -156 -41.25 -140 -41.25 -112 C -41.25 -92 -28.9 -62 0 -52 Z';

/** The sign of the product, large: one petal for each part of a visit. */
export function GreatFlower() {
    const id = useId();
    return (
        <svg viewBox="-170 -170 340 340" className="flower" aria-hidden>
            <defs>{jobs.map((_, i) => { const c = areas[endTones[i]!]; return <linearGradient key={i} id={`${id}${i}`} x1="0" y1="0" x2="0" y2="1"><stop offset="0" stopColor={c.light} /><stop offset="1" stopColor={c.base} /></linearGradient>; })}</defs>
            {jobs.map((Icon, i) => <g key={i} transform={`rotate(${i * 45})`}><path d={leaf} fill={`url(#${id}${i})`} /><g transform={`translate(0 -124) rotate(${i * -45})`}><g transform="translate(-11 -17)"><Icon size={22} color="#fff" strokeWidth={2} /></g></g></g>)}
        </svg>
    );
}

const Phone = ({ src, alt, children }: { src: string; alt: string; children?: ReactNode }) => <div className="phone"><div className="scr"><img src={src} alt={alt} loading="lazy" />{children}</div></div>;
/** A real person, as a large petal. The part with the face always stays visible. */
function Person({ photo, side, children }: { photo: string; /** Another part of the width, in hundredths. */ side?: number; children: ReactNode }) {
    const p = photos[photo]!;
    return (
        <div className="real">
            <picture><source media="(max-width: 800px)" srcSet={`/site/photos/small/${photo}.webp`} /><img className="person" src={`/site/photos/${photo}.webp`} alt={p.alt} fetchPriority="high" style={{ objectPosition: `${side ?? p.at[0] * 100}% ${p.at[1] * 100}%` }} /></picture>
            {children}
        </div>
    );
}
const Ticks = ({ words }: { words: string[] }) => <ul className="ticks">{words.filter((w) => w.trim() !== '').map((w) => <li key={w}><Check size={20} strokeWidth={3} aria-hidden /><span>{w}</span></li>)}</ul>;

const looks: Record<string, { area: Area; units: string }> = { 'solo-gp': { area: 'day', units: 'Doctors who work with you' }, centre: { area: 'centres', units: 'Doctors who work with you' }, diagnostics: { area: 'setup', units: 'Places where you work' }, hospital: { area: 'store', units: 'Beds in your hospital' } };

function Counter({ packages }: { packages: SitePackage[] }) {
    const [key, setKey] = useState(packages.find((p) => p.key === 'centre')?.key ?? packages[0]!.key);
    const [units, setUnits] = useState<Record<string, number>>({ 'solo-gp': 1, centre: 3, diagnostics: 1, hospital: 40 });
    const p = packages.find((x) => x.key === key) ?? packages[0]!;
    const n = units[p.key] ?? 1;
    const step = p.per === 'bed' ? 10 : 1;
    const set = (v: number) => setUnits({ ...units, [p.key]: Math.min(2000, Math.max(step, v)) });
    return (
        <div className="calc">
            <div><b style={{ fontSize: 22 }}>Count it for your place</b><div className="kinds" role="radiogroup" aria-label="Which package">{packages.map((x) => <button key={x.key} type="button" role="radio" aria-checked={x.key === p.key} onClick={() => setKey(x.key)}>{x.title}</button>)}</div></div>
            <div><p id="units">{looks[p.key]?.units ?? p.per}</p><div className="stp"><button type="button" aria-label="Fewer" disabled={n <= step} onClick={() => set(n - step)}><Minus size={24} aria-hidden /></button><output aria-labelledby="units">{n}</output><button type="button" aria-label="More" onClick={() => set(n + step)}><Plus size={24} aria-hidden /></button></div></div>
            <div style={{ flex: 1, minWidth: 230 }} aria-live="polite"><p className="big" data-testid="total">{money(siteTotal(p, n))} a month</p><p>{p.title}, {n} times {money(p.cents)}</p></div>
            <a className="btn pale" href={`/join?package=${p.key}`}>Begin with this</a>
        </div>
    );
}

/** What stands beside the first words of a page for one kind of reader. */
const faces: Record<string, string> = { doctors: 'diary', centres: 'owner', laboratories: 'lab', hospitals: 'bed', shops: 'shop', patients: 'queue' };
const people: Record<string, string> = { doctors: '5327921', centres: '1181519', laboratories: '8770727', hospitals: '6129192', shops: '6169652', patients: '4867670' };
const starts: Record<string, string> = { doctors: '/join?package=solo-gp', centres: '/join?package=centre', laboratories: '/join?package=diagnostics', hospitals: '/join?package=hospital', shops: '/sell', patients: '/sign-in' };
const tops: Record<string, string> = { 'top-prices': '/join', 'top-switch': '/join', 'top-safety': '/privacy', 'top-news': '/join', 'top-agents': '/agents/begin' };

/** The first part of each page but the home page: one sentence, one button, and a look at the work. */
export function SiteTop({ content, section, here, inside, children }: { content: SiteContent; section: string; here: string; inside?: boolean; children?: ReactNode }) {
    const w = (key: string) => siteWord(content, section, key);
    const face = faces[section];
    const own = content.pictures[section];
    return (
        <header><section data-tone={siteTone(content, section)} className="top"><div className="w">
            <SiteNav here={here} inside={inside} />
            <div className={`tg ${face ? '' : 'plain'}`}><div><h1>{w('headline')}</h1><p className="lead">{w('text')}</p><div className="cta"><a className="btn ink" href={starts[section] ?? tops[section] ?? '/join'}>{w('button')}</a>{face && section !== 'patients' && <a className="btn ring" href="/prices">See the prices</a>}</div>{children}</div>
                {face && <Person photo={people[section]!} side={section === 'hospitals' ? 100 : undefined}>{section === 'patients' ? <Phone src={own ? `/website/picture/${own}` : `/site/${face}.webp`} alt="A patient sees on the phone that she is next" /> : <div className="desk"><img src={own ? `/website/picture/${own}` : `/site/${face}.webp`} alt="" /></div>}</Person>}</div>
        </div></section></header>
    );
}

/** One page of the public website. HQ sees the same one in the editor. */
export function Site({ page, news, content, packages, extras, vendor, inside, still }: SiteProps) {
    const say = (section: string) => (key: string) => siteWord(content, section, key);
    const plan = sitePlan(content, page);
    const own = (section: string, other: string) => (content.pictures[section] ? `/website/picture/${content.pictures[section]}` : other);

    const parts: Record<string, () => ReactNode> = {
        start: () => {
            const w = say('start');
            return (
                <header key="start"><section data-tone={siteTone(content, 'start')} style={{ overflow: 'hidden' }}><div className="w">
                    <SiteNav here="home" inside={inside} />
                    <div className="hg"><div><h1>{w('headline')}</h1><p className="lead">{w('text')}</p><div className="cta"><a className="btn ink" href="#packages">{w('button')}</a><a className="btn ring" href="/switch">{w('second')}</a></div>{!inside && <p className="small only-small"><a href="/sign-in" className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">Here already? Sign in</a></p>}<p className="small">{w('small')}</p></div>
                        <Person photo="4989166"><Phone src={own('start', '/site/queue.webp')} alt="A patient sees on the phone that she is next" /><ul className="chips">{([[CalendarDays, 'Diary', 'centres'], [Video, 'Online visits', 'control'], [FileHeart, 'Patient files', 'money'], [Wallet, 'Bills', 'support']] as [LucideIcon, string, Area][]).map(([Icon, name, area]) => <li key={name} style={{ background: areas[area].base }}><Icon size={20} aria-hidden />{name}</li>)}</ul></Person></div>
                </div></section></header>
            );
        },
        changes: () => {
            const w = say('changes');
            const tones = ['pink', 'sun', 'white', 'night'];
            const shows = [<WaitingRoom key="1" />,
                <div key="2" className="v"><div className="bub">Thandi, your visit is tomorrow at 09:30 at Sunrise Medical Centre.<div className="pills"><span className="pill">I will come</span><span className="pill">Change it</span></div></div><div className="bub">Yes, I will come.</div></div>,
                <div key="3" className="v sheet"><div><span>Allergy</span><b className="text-bad">Penicillin</b></div><div><span>Medicine</span><b>2 each day</b></div><div><span>Last result</span><b>12 December</b></div></div>,
                <div key="4" className="v sheet"><div><span className="flex items-center gap-2.5"><WifiOff size={24} aria-hidden />No internet since 10:42</span><b className="pill">Works on</b></div><div><span>Waiting to be sent</span><b>3 people, 2 payments</b></div></div>];
            return (
                <div className="w"><h2 style={{ maxWidth: '15em' }}>{w('headline')}</h2><div className="pr">{shows.map((show, i) => <div key={i} data-tone={tones[i]} className={`${i === 0 || i === 3 ? 'wide' : ''} ${i === 2 ? 'pale2' : ''}`}><p className="was">{w(`was${i + 1}`)}</p><h3>{w(`title${i + 1}`)}</h3><p>{w(`text${i + 1}`)}</p>{show}</div>)}</div></div>
            );
        },
        follow: () => {
            const w = say('follow');
            return (
                <div className="w"><h2>{w('headline')}</h2><p className="lead">{w('text')}</p>
                    <ol className="steps" tabIndex={0} aria-label="The steps of a visit">{['book', 'queue', 'online', 'pass', 'pay'].map((p, i) => <li key={p}><span className="n">{i + 1}</span><Phone src={`/site/${p}.webp`} alt="">{i === 2 && <OnCamera />}</Phone><h3>{w(`title${i + 1}`)}</h3><p>{w(`text${i + 1}`)}</p></li>)}</ol></div>
            );
        },
        places: () => {
            const w = say('places');
            const kinds: [LucideIcon, string, string, string][] = [[Building2, 'green', '', 'centres'], [Stethoscope, 'sun', 'diary', 'doctors'], [FlaskConical, 'teal', 'lab', 'laboratories'], [Hospital, 'indigo', 'bed', 'hospitals'], [Package, 'orange', 'shop', 'shops']];
            return (
                <div className="w"><h2>{w('headline')}</h2><div className="who">{kinds.map(([Icon, tone, picture, to], i) => {
                    const n = i + 1;
                    const words = <><div className="hd"><Icon size={44} aria-hidden /><h3>{w(`title${n}`)}</h3></div><p>{w(`text${n}`)}</p><Ticks words={[1, 2, 3].map((j) => w(`point${n}${j}`))} />{n === 5 && <p>{money(vendor.shop)} each month for a shop, and {money(vendor.branch)} for each further branch.</p>}<a className="on" href={`/for/${to}`}>{sitePage(to).name}<ArrowRight size={22} aria-hidden /></a></>;
                    return i === 0 ? <article key={tone} data-tone={tone} className="first"><div>{words}<p className="small">Example screen with made-up numbers.</p></div><img src={own('places', '/site/owner.webp')} alt="" loading="lazy" /></article>
                        : <article key={tone} data-tone={tone}>{words}<div className="sh"><img src={`/site/${picture}.webp`} alt="" loading="lazy" /></div></article>;
                })}</div></div>
            );
        },
        money: () => {
            const w = say('money');
            return (
                <div className="w two"><div><h2>{w('headline')}</h2><p className="lead">{w('text')}</p><Ticks words={[w('point1'), w('point2'), w('point3')]} /></div>
                    <div className="flow"><div className="box"><span className="ic" data-area="support"><UserRound size={32} aria-hidden /></span><span><b>Your patient pays {money(45_000)}</b>Card, bank transfer or cash</span></div><p className="dn">straight to you</p><div className="box sunny"><span className="ic" data-area="money"><Landmark size={32} aria-hidden /></span><span><b>Your bank account</b>Your payment provider may charge its own fee</span></div><p className="dn dots">only the package, once a month</p><div className="box"><span className="ic" data-area="centres"><Sparkles size={30} aria-hidden /></span><span><b>Black and White Medicals</b>One clear price</span></div></div></div>
            );
        },
        switch: () => {
            const w = say('switch');
            return <div className="w"><h2>{w('headline')}</h2><ol className="sg">{[1, 2, 3, 4].map((n) => <li key={n}><p className="big" aria-hidden>{n}</p><h3>{w(`title${n}`)}</h3><p>{w(`text${n}`)}</p></li>)}</ol><div className="cta"><a className="btn ink" href="/join">{w('button')}</a></div></div>;
        },
        packages: () => (
            <div className="w"><h2>{say('packages')('headline')}</h2>
                <div className="pk">{packages.map((p) => <article key={p.key} data-area={looks[p.key]?.area ?? 'centres'} className={p.key === 'centre' ? 'best' : ''}><h3>{p.title}</h3><p className="for">{p.for}</p><p className="price">{money(p.cents)}</p><p>per {p.per}, each month</p><Ticks words={p.gets} /><a className={`btn ${p.key === 'centre' ? 'sunny' : 'bg-k text-white'}`} href={`/join?package=${p.key}`}>Choose {p.title}</a></article>)}</div>
                <Counter packages={packages} />
                <p style={{ marginTop: 34, fontWeight: 600 }}>Extras for any package that does not have them, each month per centre:</p>
                <ul className="add">{extras.map((e) => <li key={e.key}>{e.title} <b>{e.cents === null ? 'coming' : money(e.cents)}</b></li>)}</ul></div>
        ),
        safety: () => {
            const w = say('safety');
            return (
                <div className="w two"><div><h2>{w('headline')}</h2><p className="lead">{w('text')}</p><Ticks words={[1, 2, 3, 4].map((n) => w(`point${n}`))} /></div>
                    <div className="ask" role="img" aria-label="Example: a patient reads who asks for the file, and says yes with a code"><div aria-hidden><h3>Rivonia Heart Centre asks to read your file</h3><p style={{ marginTop: 10 }}>For your visit on 14 January. You can stop it at any time.</p><p className="code">{[4, 7, 1, 9, 0, 2].map((n) => <b key={n}>{n}</b>)}</p><div className="cta"><span className="btn bg-good text-white">Yes, share</span><span className="btn bg-line">No</span></div></div></div></div>
            );
        },
        'safety-more': () => {
            const w = say('safety-more');
            return <div className="w"><h2>{w('headline')}</h2><dl className="cases">{[1, 2, 3, 4, 5, 6].filter((n) => w(`title${n}`).trim() !== '').map((n) => <div key={n}><dt>{w(`title${n}`)}</dt><dd>{w(`text${n}`)}</dd></div>)}</dl></div>;
        },
        news: () => <div className="w"><h2>{say('news')('headline')}</h2><div className="ncs">{news.map((n) => <NewsCard key={n.slug} piece={n} />)}</div><p className="cta"><a className="btn ink" href="/news">All news</a></p></div>,
        customers: () => <div className="w"><h2>{say('customers')('headline')}</h2><div className="says">{sitePairs(content, 'customers', 'quote', 'name', 3).map((q) => <figure key={q.first}><blockquote>{q.first}</blockquote><figcaption>{q.second}</figcaption></figure>)}</div></div>,
        questions: () => <div className="w faq"><h2>{say('questions')('headline')}</h2><div>{sitePairs(content, 'questions', 'question', 'answer', 6).map((q, i) => <details key={q.first} open={i === 0}><summary>{q.first}<Plus size={24} aria-hidden /></summary><p>{q.second}</p></details>)}</div></div>,
    };

    /** Today beside tomorrow, and then a day with it. The same for each kind of reader. */
    const helps = (key: string) => {
        const w = say(key);
        return (
            <div className="w"><h2>{w('headline')}</h2>
                <ol className="ba">{[1, 2, 3].map((n) => <li key={n}><p className="now"><span>Today</span>{w(`was${n}`)}</p><div><h3>{w(`title${n}`)}</h3><p>{w(`text${n}`)}</p></div></li>)}</ol>
                <h2 className="second">{w('day')}</h2><ol className="hours">{[1, 2, 3, 4].filter((n) => w(`do${n}`).trim() !== '').map((n) => <li key={n}><b className="num">{w(`time${n}`)}</b><p>{w(`do${n}`)}</p></li>)}</ol></div>
        );
    };
    const first = plan[0]!;

    return (
        <SiteFrame still={still}>
            {first === 'start' ? parts.start!() : <SiteTop content={content} section={first} here={page} inside={inside} />}
            <main>
                {plan.slice(1, -1).filter((k) => k !== 'news' || news.length > 0).map((k) => <section key={k} id={k} data-tone={siteTone(content, k)} className="sec">{k.endsWith('-help') ? helps(k) : parts[k]!()}</section>)}
                <SiteEnd content={content} section={plan.at(-1)} packages={plan.includes('packages') ? '#packages' : '/prices'} />
            </main>
            <SiteFoot />
        </SiteFrame>
    );
}

/** The last part of each page. */
export function SiteEnd({ content, packages, section = 'join' }: { content: SiteContent; packages: string; section?: string }) {
    const w = (key: string) => siteWord(content, section, key);
    const to = { 'join-shops': '/sell', 'join-patients': '/sign-in', 'join-agents': '/agents/begin' }[section] ?? '/join';
    return <section id="join" data-tone={siteTone(content, section)} className="end"><GreatFlower /><Team /><div className="sec"><div className="w"><div className="in"><h2>{w('headline')}</h2><p className="lead">{w('text')}</p><div className="cta"><a className="btn sunny" href={to}>{w('button')}</a>{section === 'join' && <a className="btn pale" href={packages}>See the packages</a>}</div></div></div></div></section>;
}
