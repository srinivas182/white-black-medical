import { sitePage } from '@bwm/domain/website';
import { Head } from '@inertiajs/react';
import { Site, type SiteProps } from '@/site/Site';

export default function Website(props: SiteProps) {
    const page = sitePage(props.page);
    return (
        <>
            <Head title={page.title}><meta head-key="about" name="description" content={page.about} /></Head>
            <Site {...props} />
        </>
    );
}
