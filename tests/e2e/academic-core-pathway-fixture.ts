import { readFileSync } from 'node:fs';
import { join } from 'node:path';

export type PathwayFixture = {
    revisionTitle: string;
    draftTitle: string;
    course: string;
    revision: string;
    version: string;
    entry: string;
};

export function academicPathwayFixture(suffix: string): PathwayFixture {
    return JSON.parse(
        readFileSync(join(process.env.PORTAL_E2E_RUN!, `academic-core-${suffix}.fixture.json`), 'utf8'),
    ) as PathwayFixture;
}
