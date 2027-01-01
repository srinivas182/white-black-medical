import { siteWord } from '@bwm/domain/website';
import { Head } from '@inertiajs/react';
import { Site, type SiteProps } from '@/site/Site';

export default function Website(props: SiteProps) {
    return (
        <>
            <Head title="One system for doctors, centres, laboratories and hospitals"><meta head-key="about" name="description" content={siteWord(props.content, 'start', 'text')} /></Head>
            <Site {...props} />
        </>
    );
}
