import { readFileSync } from 'node:fs';
import { join } from 'node:path';

export type PathwayFixture = {
    department: string;
    specialization: string;
    level: string;
};

/**
 * academic-core-fixtures.php seeds the shared programme, pathway and programme
 * level per project when the server boots and records the option labels here,
 * because the structure screens that used to create them no longer offer writes.
 */
export function academicPathwayFixture(suffix: string): PathwayFixture {
    return JSON.parse(
        readFileSync(join(process.env.PORTAL_E2E_RUN!, `academic-core-${suffix}.fixture.json`), 'utf8'),
    ) as PathwayFixture;
}
