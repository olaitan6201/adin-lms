import type { ExamKeyLines, SebDesk } from '@/types/assessments/seb';

/**
 * The wording the SEB panel says, kept apart from the form that renders it.
 *
 * Every string here explains a rule the server owns rather than a rule the panel can change, so it is copy to
 * read once and not a value to compute. The two helpers that name counts and line numbers stay private because
 * only the sentences above use them.
 */

/** What the switch is and is not, said to the person who sets it. */
export const SEB_SCOPE = 'SEB locks the browser this sitting’s paper opens in. It does not check who is at the '
    + 'keyboard, and it cannot see another device or a second screen in the room.';

/** Where a key comes from, following the official integration material. */
export const KEY_SOURCE = 'A key belongs to one SEB build with one set of settings, so every SEB version and platform '
    + 'your candidates sit on needs its own. Read it from SEB’s Exam preferences after SEB has opened the '
    + 'configuration below, and do not save that file again on the way: re-saving changes the key.';

/** What a pasted line has to look like, said once rather than on every rejected line. */
export const KEY_FORMAT = 'One key per line: the 64-character hash SEB reports for this sitting, which is a SHA-256 '
    + 'value written out in hexadecimal. Blank lines are spacing and are ignored.';

/** What the sitting's file is, in whichever of its two forms an identity puts it. */
export function configFile(sealing: boolean): string {
    if (! sealing) {
        return 'The configuration carries this sitting’s conditions and the hall address it opens on. It carries '
            + 'no quit link, so a candidate is released by Safe Exam Browser’s own quit control, and while this box '
            + 'is empty the file is served plain — so nothing in it is treated as secret.';
    }

    return 'The configuration is sealed to the certificate in this box: each download wraps a fresh key that only a '
        + 'machine holding that certificate’s private key can unwrap. It still carries no quit link, and nothing in '
        + 'it is treated as secret — a candidate who opens it on a registered machine reads every setting in it.';
}

/** What attaching an identity buys and costs, since a seat without the private key cannot open the file. */
export const CERTIFICATE_NOTE = 'Paste the public half of an identity whose private key is installed on every machine a '
    + 'candidate sits this paper on. SEB unwraps the configuration with that private key, so a seat without it '
    + 'cannot open the file at all: seal a sitting only after one seat has opened it. Leaving the box empty serves '
    + 'the file plainly, which is the right answer for a hall with no certificate infrastructure.';

function keyWords(count: number): string {
    return `${count} key${count === 1 ? '' : 's'}`;
}

/** The lines a lecturer has to go back to, named so the fix is not a search. */
function lineWords(numbers: number[]): string {
    const listed = numbers.map((line) => line.toString()).join(', ');

    return numbers.length === 1 ? `Line ${listed}` : `Lines ${listed}`;
}

/** What the sitting holds and what this field would write, said as two facts rather than one confident number. */
export function reported(seb: SebDesk, lines: ExamKeyLines): string {
    const held = seb.keys.length === 0
        ? 'This sitting holds no key yet, so no SEB client would be let in on it.'
        : `This sitting holds ${keyWords(seb.keys.length)}.`;
    const saved = lines.keys.length === 0
        ? ' An empty field saves no key at all, which turns every SEB client away.'
        : ` This field would save ${keyWords(lines.keys.length)}.`;

    return `${held}${saved} Deleting a line stops accepting that build; the settings inside the file do not change.`;
}

/** The lines that are not keys, and what that costs this save. */
export function refusalWords(numbers: number[]): string {
    return `${lineWords(numbers)} ${numbers.length === 1 ? 'is' : 'are'} not a Browser Exam Key, so this field will not save.`;
}

/** What the sitting holds, stated once its rules are fixed and the desk can only read them back. */
export function held(seb: SebDesk): string {
    if (! seb.required) {
        return 'This sitting asks for no particular browser, and no key is held against it.';
    }

    const sealed = seb.certificate === null
        ? 'its configuration is served plain'
        : 'its configuration is sealed to the certificate it carries';

    return `This sitting is sat only inside Safe Exam Browser, it accepts ${keyWords(seb.keys.length)}, and ${sealed}.`;
}
