import { CatalogueCourseRow } from './CatalogueCourseRow';
import type { CatalogueProps } from './catalogueTypes';
import { RegistryTable } from './RegistryPanel';

export function CatalogueCourses({
    entries,
    levels,
    prerequisites,
}: Pick<CatalogueProps, 'entries' | 'levels' | 'prerequisites'>) {
    return (
        <>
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
                        />
                    ))}
                </RegistryTable>
            )}
        </>
    );
}
