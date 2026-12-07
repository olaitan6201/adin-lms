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
    /**
     * `material_versions.revision`. A saved copy carries the revision it was taken at, so the page can
     * tell a replaced file from a current one without downloading either. Replacing a file never
     * changes the bytes already on the device.
     */
    revision: number;
    download: string;
};

/**
 * The two counts behind the `Available to save` tile. Both are read off the authorised rows
 * server-side and are `0` for an empty library, so the page never counts `materials` itself.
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

/**
 * The state of a `Download all available` run. `failures` names each file the device could not keep,
 * so a partial run is reported instead of swallowed.
 */
export type SaveBatch = {
    done: number;
    total: number;
    current: string;
    failures: string[];
    finished: boolean;
};

/** The one file the screen is writing to, or deleting from, the device library right now. */
export type PendingMaterial = {
    id: string;
    action: 'save' | 'remove';
};
