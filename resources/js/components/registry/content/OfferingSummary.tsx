import { modeLabels, type ContentOffering } from '@/types/registry/content';

export function OfferingSummary({ offering }: { offering: ContentOffering }) {
    const delivery = offering.delivery ? modeLabels[offering.delivery] ?? offering.delivery : 'Mode not set';
    const lecturers = offering.lecturers.length > 0 ? offering.lecturers.join(', ') : 'No lecturer allocated';

    return (
        <p className="text-[13px] text-ink-500">
            <span className="font-mono text-ink-700">{offering.reference}</span>
            {' · '}
            {offering.title}
            {' · '}
            {offering.context ?? 'No term set'}
            {' · '}
            {delivery}
            {' · '}
            {lecturers}
        </p>
    );
}
