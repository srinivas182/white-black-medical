import { films, type FilmKey } from '@bwm/domain/films';
import { router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { CentreShell } from '@/kit/CentreShell';
import { FilmList, FilmPlayer } from '@/kit/film';
import type { CentreFrame } from '@/kit/page';
import { Button, Card } from '@/kit/ui';

/** Short films for the team: how to do one thing. */
export default function Films({ films: keys, open, ...frame }: CentreFrame & { films: FilmKey[]; open: string }) {
    const film = films.find((f) => f.key === open && keys.includes(f.key));
    const more = keys.filter((k) => k !== film?.key);
    return (
        <CentreShell at="help" title={film?.title ?? 'Short films'} frame={frame}>
            <div className="mb-4"><Button quiet icon={ArrowLeft} onClick={() => router.visit('/centre/help')}>Help</Button></div>
            {film && <Card><FilmPlayer key={film.key} film={film} /></Card>}
            <Card title={film ? 'More films' : 'Choose one'} note="Only about pages that are in your menu" className="mt-4">{more.length ? <FilmList keys={more} /> : <p>No other film yet.</p>}</Card>
        </CentreShell>
    );
}
