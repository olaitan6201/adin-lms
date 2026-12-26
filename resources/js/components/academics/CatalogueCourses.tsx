import { CatalogueAssignment } from './CatalogueAssignment';
import { CatalogueCourseRow } from './CatalogueCourseRow';
import type { Authoring, CatalogueProps } from './catalogueTypes';
import { RegistryTable } from './RegistryPanel';

export function CatalogueCourses({
    entries,
    levels,
    prerequisites,
    courseOutcomes,
    authoring,
}: Pick<CatalogueProps, 'entries' | 'levels' | 'prerequisites' | 'courseOutcomes'> & {
    authoring: Authoring;
}) {
    return (
        <>
            <CatalogueAssignment authoring={authoring} levels={levels} />
            {entries.length === 0 && <p>No courses in this version.</p>}
            {entries.length > 0 && (
                <RegistryTable
                    grouped
                    title="Catalogue courses"
                    columns={['Code', 'Course', 'Credits', 'Requirement', 'Details']}
                >
                    {entries.map((entry) => (
                        <CatalogueCourseRow
                            key={entry.id}
                            entry={entry}
                            entries={entries}
                            levels={levels}
                            prerequisites={prerequisites}
                            outcomes={courseOutcomes.filter(
                                (outcome) => outcome.curriculum_course_id === entry.id,
                            )}
                        />
                    ))}
                </RegistryTable>
            )}
        </>
    );
}
