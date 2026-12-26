import { lazy, Suspense } from 'react';
import { CourseDisclosure } from './CourseDisclosure';
import type { Material } from './contracts';

const ResourceFields = lazy(() => import('./ResourceFields'));

interface ResourceFormProps {
    action: string;
    item?: Material;
}

/**
 * The panel a lecturer opens to file a resource revision.
 *
 * The fields arrive on demand: the rich text editor they write with is the largest module a course page can
 * reach, and a learner reading the resource never opens this panel. Nothing is asked of the person waiting for
 * it — the trigger is the panel's own label, and the fields are there when it opens.
 */
export function ResourceForm({ action, item }: ResourceFormProps) {
    return (
        <CourseDisclosure label={item ? 'Replace resource' : 'Add a resource'} deferred>
            <Suspense fallback={null}>
                <ResourceFields action={action} item={item} />
            </Suspense>
        </CourseDisclosure>
    );
}
