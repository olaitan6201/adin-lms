/**
 * One authorised file. The key names and their order are frozen by
 * `tests/Feature/Learning/StudentDownloadsTest.php` (`ROW`), so the page reads exactly these and
 * asks for nothing else — `object_key` in particular never reaches the browser.
 */
export type StudentDownloadFile = {
    id: string;
    title: string;
    /** Not displayed. It is the value the server counts for `summary.courseCount`. */
    courseCode: string;
    /** `"<course code> · <curriculum course title>"`, spelled by the service. Display only. */
    course: string;
    filename: string;
    bytes: number;
    download: string;
};

/**
 * The two counts behind the KPI tile. Both are read off the authorised rows server-side and are
 * `0` for an empty library, so the page never counts `materials` itself.
 */
export type StudentDownloadsSummary = {
    fileCount: number;
    courseCount: number;
};

/** Payload for the learner's download register. */
export type StudentDownloadsData = {
    materials: StudentDownloadFile[];
    summary: StudentDownloadsSummary;
};

/** The only state words this screen can defend; `Supported` would claim an audit that has not run. */
export type StudentClaimState = 'Available' | 'Where available' | 'Device dependent' | 'Target';

/** One claim row on a capability card. The badge tone is resolved from the state, never supplied. */
export type StudentClaimRow = {
    label: string;
    state: StudentClaimState;
};
