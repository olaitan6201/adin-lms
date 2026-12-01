import { readFileSync } from 'node:fs';
import { join } from 'node:path';

export type PathwayFixture = {
    revisionTitle: string;
};

/**
 * academic-core-fixtures.php seeds the pathway version and its assigned revision per
 * project when the server boots, because the desk is view-only.
 */
export function academicPathwayFixture(suffix: string): PathwayFixture {
    return JSON.parse(
        readFileSync(join(process.env.PORTAL_E2E_RUN!, `academic-core-${suffix}.fixture.json`), 'utf8'),
    ) as PathwayFixture;
}
