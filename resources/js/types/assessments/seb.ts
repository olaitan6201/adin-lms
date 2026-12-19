/**
 * The Safe Exam Browser condition of one sitting, in the shape the platform writes it.
 *
 * Keys mirror the server exactly. The hall's `seb` is built by `Student\StudentExams::hall()` and the paper's by
 * `ExamSessionController::show()`, both from the lockdown policy `Examination::readLockdown()` normalises; the
 * desk's `seb` is the staff read of the same condition, sent beside the sitting's other conditions and gated by
 * the permission that writes them. Nothing here is derived on the page, and no field reports whether any
 * particular client is running SEB right now — the server answers that when it checks a request, and the page
 * never sees the check.
 *
 * A sitting can be set to be sat in SEB, which locks the **environment** the paper is opened in. SEB does not
 * see another device, a second screen or a person beside the candidate, it does not verify who is sitting at
 * the keyboard, and it does not replace an invigilator. No copy attached to these shapes may claim otherwise.
 *
 * The `.seb` file behind `configUrl` is generated from the sitting's own lockdown policy. A sitting with no
 * certificate is served under the plain `plnd` prefix, and whatever is in that file can be read by anyone the
 * door admits; a sitting that carries an X.509 identity is sealed to it, so only a machine holding the matching
 * private key reads the settings back. Neither form makes the file a place to keep a secret: a candidate who
 * opens it on a registered machine reads every setting in it, so no surface may call its contents confidential.
 *
 * @see https://safeexambrowser.org/developer/seb-integration.html
 * @see https://safeexambrowser.org/developer/documents/SEB-Specification-BrowserExamKey.pdf
 */

/** What a candidate is handed about this sitting's SEB condition, in the hall and on the paper alike. */
export interface SebHall {
    /** The lecturer's `require_seb` switch for the sitting: the server turns away a client whose key the sitting does not list. */
    required: boolean;
    /** The sitting's generated `.seb` file, on the candidate's own door, answered only while the slot window is open. */
    configUrl: string;
    /** The same address in SEB's `sebs://` form, which starts SEB with this sitting's settings. */
    launchUrl: string;
    /** The SEB download page, for a candidate whose device has no exam client on it yet. */
    helpUrl: string;
}

/** What the conditions desk is shown about the same sitting, before it and without the candidate's door. */
export interface SebDesk {
    /** The switch as the sitting holds it now, which is what the desk's own control starts from. */
    required: boolean;
    /**
     * The Browser Exam Keys the sitting accepts, as its policy holds them, oldest form first.
     *
     * They are listed rather than counted because the desk writes the whole list on every save: a field that
     * showed only a number would let an empty paste read as "add nothing" while it actually removed every key
     * the sitting had. A key is not a secret — it is the hash a candidate's own SEB prints for the file this
     * desk hands out — so showing it to the person who set it costs nothing.
     */
    keys: string[];
    /**
     * The PEM of the identity this sitting's file is sealed to, or null while the file is served plainly.
     *
     * It is the whole certificate rather than a note that one exists because the desk writes the field back on
     * every save: a panel seeded with nothing would clear the seal on an unrelated save. A certificate is the
     * public half of an identity and travels inside the file itself, so reading it back to the person who
     * attached it reveals nothing they do not already hold.
     */
    certificate: string | null;
    /** The staff download of the same file a candidate's SEB opens, behind the permission that writes the conditions. */
    configUrl: string;
}

/**
 * One Browser Exam Key as an invigilator copies it out of SEB.
 *
 * The key is the SHA-256 hash of the SEB build's code signature, the settings in use and a per-file salt,
 * written out Base16: "The result should be a SHA256 hash value (32 Bytes, 64 chars string when encoded
 * Base16)". The official material gives the length and the alphabet, and pins lower case for Base16 only in
 * the Config Key calculation, so this guard takes either case and leaves the ruling to the server.
 *
 * @see https://safeexambrowser.org/developer/documents/SEB-Specification-BrowserExamKey.pdf
 */
export const browserExamKeyPattern = /^[0-9a-fA-F]{64}$/;

/** How many keys one sitting holds, the same cap `Examination::readLockdown()` applies server-side. */
export const examKeyLimit = 12;

/** The lines a lecturer pasted, split into what the sitting can hold and what it cannot. */
export type ExamKeyLines = {
    /** The keys, in the order they were typed, with the surrounding spaces removed. */
    keys: string[];
    /** The one-based line numbers of the lines that carry something and are not a key. */
    malformed: number[];
};

/**
 * Read the key field as the server will: blank lines are spacing, the rest is one key per line.
 *
 * Nothing here is normalised into the record — a key with the wrong number of characters stays on the line
 * the lecturer typed it, because a field that quietly drops a line saves a list nobody pasted. The count is
 * only ever what this page saw; the server revalidates the whole list on its own.
 */
export function readExamKeys(text: string): ExamKeyLines {
    const keys: string[] = [];
    const malformed: number[] = [];

    text.split('\n').forEach((line, index) => {
        const typed = line.trim();

        if (typed === '') {
            return;
        }

        if (browserExamKeyPattern.test(typed)) {
            keys.push(typed);

            return;
        }

        malformed.push(index + 1);
    });

    return { keys, malformed };
}
