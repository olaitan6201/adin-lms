<?php

namespace App\Services\Assessment;

use App\Models\Examination;
use Illuminate\Support\Str;

/**
 * The Safe Exam Browser settings a sitting hands out, and the client check that file makes possible.
 *
 * Every setting is derived from the lockdown policy the examination already carries: the file states no rule
 * the hall does not enforce itself, and a switch the hall does not model invents no setting here. Key names and
 * their documented defaults come from the "SEB Configuration Setting Keys" specification
 * (https://safeexambrowser.org/developer/documents/SEB-Specification-ConfigKeys.pdf), which also states that a
 * key the file leaves out takes the documented default. A switch that is on writes the restrictive value of the
 * keys that stand for it; a switch that is off leaves them out, so the client keeps the default the
 * specification prints for it and the hall simply never claims a restriction it did not set.
 *
 * SERVING, AND WHAT IT COSTS. A sitting with no certificate in its policy is written under the `plnd` prefix
 * (https://safeexambrowser.org/developer/seb-file-format.html), so every setting in it is readable by anyone the
 * download door admits. A sitting that carries an X.509 identity is sealed to it by `SebCipher` instead: a fresh
 * key wraps each file and only a machine holding that certificate's private key reads the settings back. Neither
 * mode changes what may be written here. Nothing secret belongs in this file either way — the seal is a transport
 * guarantee for a hall, not a vault, and a candidate who opens the file on a registered machine reads every
 * setting in it. The Browser Exam Keys stay on the server in both modes: they are what a client proves, not what
 * a client needs, and a file that carried one would hand out the answer instead of asking for it.
 *
 * What is deliberately not shipped: no quit link (`quitURL`) and no exam-name key. The ConfigKeys
 * specification writes `quitURL` as the link whose detection ends the session — SEB quits on it even when
 * `allowQuit` is false, and `quitURLRestart` defaults to restarting the sitting rather than leaving it — and
 * an examination-bound file cannot name the attempt-bound page that detection would land on. The same
 * specification carries no key for an exam title or signature, so the sitting's identifier lives in the
 * download filename instead. A guessed key would be a setting SEB quietly ignores.
 */
final class SebConfig
{
    /**
     * The header a SEB client adds to every exam request: a SHA256 hash of the absolute requested URL
     * concatenated with the Browser Exam Key, "again a SHA256 hash value (32 Bytes, 64 chars string when
     * encoded Base16)". The server rebuilds it from the URL and each key the sitting lists.
     *
     * @see https://safeexambrowser.org/developer/documents/SEB-Specification-BrowserExamKey.pdf
     */
    public const HEADER = 'X-SafeExamBrowser-RequestHash';

    /** Where a candidate who has no Safe Exam Browser yet is sent to get one. */
    public const HELP_URL = 'https://safeexambrowser.org/download_en.html';

    /** The four bytes telling a SEB client the following settings are unencrypted. */
    public const PLAIN_PREFIX = 'plnd';

    /**
     * The settings this sitting's policy describes, in the order the file writes them.
     *
     * @return array<string, bool|int|string>
     */
    public static function settings(Examination $exam): array
    {
        $policy = $exam->lockdown();
        $settings = [
            'startURL' => route('student.exams'),
            'sebConfigPurpose' => 0,
            'sendBrowserExamKey' => true,
            'browserURLSalt' => true,
        ];

        if ($policy['require_fullscreen']) {
            $settings['browserViewMode'] = 1;
            $settings['showTaskBar'] = false;
        }

        if ($policy['block_devtools']) {
            $settings['allowDeveloperConsole'] = false;
        }

        if ($policy['prevent_copy']) {
            $settings['enablePrivateClipboard'] = true;
            $settings['enableRightMouse'] = false;
        }

        if ($policy['prevent_print']) {
            // SEB documents no general print switch, only the reader controls that carry a PDF out: the
            // toolbar the specification says "allows to e.g. download or print a PDF document", the download
            // itself, and the insecure Acrobat plug-in.
            $settings['downloadPDFFiles'] = false;
            $settings['allowPDFReaderToolbar'] = false;
            $settings['allowPDFPlugIn'] = false;
        }

        if ($policy['block_tab_switching']) {
            $settings['allowSwitchToApplications'] = false;
            $settings['enableAltTab'] = false;
            $settings['showSideMenu'] = false;
        }

        if ($policy['auto_submit_on_breach']) {
            // The dock quit button is withdrawn, but `allowQuit` keeps its documented default of true: a
            // config with no quit password and no quit link must never strand a candidate inside the browser.
            $settings['showQuitButton'] = false;
        }

        return $settings;
    }

    /**
     * The Apple property list, as text: same sitting and same policy ⇒ byte-identical bytes.
     *
     * Nothing about the moment of rendering enters the file — no timestamp, no salt, no request data — which
     * is what makes the download a stable artefact a lecturer can hash and hand out.
     */
    public static function document(Examination $exam): string
    {
        $lines = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">',
            '<plist version="1.0">',
            '<dict>',
        ];

        foreach (self::settings($exam) as $key => $value) {
            $lines[] = self::scalar($key, $value);
        }

        $lines[] = '</dict>';
        $lines[] = '</plist>';

        return implode("\n", $lines)."\n";
    }

    /**
     * The download a SEB client opens: the settings inside their gzip wrapper, sealed to the sitting's own
     * certificate when its policy carries one and plainly readable when it does not.
     *
     * A plain file is a stable artefact — the same sitting and the same policy are the same bytes, so a lecturer
     * can hash it and hand it out. A sealed file is not: every write draws a fresh key, so two downloads of one
     * sitting differ while both open to the same settings. Neither form changes what the file says.
     *
     * @see https://safeexambrowser.org/developer/seb-file-format.html
     */
    public static function file(Examination $exam): string
    {
        $document = self::document($exam);
        $certificate = $exam->lockdown()['seb_certificate'];

        return gzencode($certificate === null
            ? self::PLAIN_PREFIX.$document
            : SebCipher::seal($document, $certificate), 9);
    }

    /** The name the candidate's browser saves the settings under. */
    public static function filename(Examination $exam): string
    {
        return 'seb-'.Str::limit(Str::slug((string) ($exam->item?->title ?: $exam->id)), 40, '').'.seb';
    }

    /**
     * The download address as SEB is asked to open it: the same absolute URL with only its scheme replaced.
     *
     * SEB reads whatever follows `sebs://` as the host serving the configuration file, so a link built by
     * encoding the whole URL points at a host that cannot exist. The project's own portal links plainly —
     * `sebs://safeexambrowser.org/exams/DemoExamGeneral.seb` for the same address over https — and the query
     * string stays readable because SEB transfers parameters from the link's own `?`/`??` to the Start URL.
     * `seb://` carries a plain http file; `sebs://` is the form that forces https.
     *
     * @param  string  $configUrl  the absolute URL of the sitting's own file
     *
     * @see https://safeexambrowser.org/developer/seb-integration.html
     */
    public static function launchUrl(string $configUrl): string
    {
        if (str_starts_with($configUrl, 'https://')) {
            return 'sebs://'.substr($configUrl, strlen('https://'));
        }

        return 'seb://'.substr($configUrl, strlen('http://'));
    }

    /**
     * Whether this request presents the hash one of the sitting's own keys produces for the URL it asked for.
     *
     * The received value is only case-normalised, never re-hashed: the client writes lowercase Base16 and a
     * URL the candidate's browser did not ask for hashes differently, which is what keeps the key secret.
     *
     * @param  list<string>  $keys
     */
    public static function matches(string $url, ?string $received, array $keys): bool
    {
        if ($received === null || $keys === []) {
            return false;
        }

        $presented = strtolower(trim($received));

        foreach ($keys as $key) {
            if (hash_equals(hash('sha256', $url.$key), $presented)) {
                return true;
            }
        }

        return false;
    }

    /** One key and its value, as the property list writes them. */
    private static function scalar(string $key, bool|int|string $value): string
    {
        $scalar = match (true) {
            is_bool($value) => '<'.($value ? 'true' : 'false').'/>',
            is_int($value) => '<integer>'.$value.'</integer>',
            default => '<string>'.htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1).'</string>',
        };

        return '    <key>'.htmlspecialchars($key, ENT_QUOTES | ENT_XML1)."</key>\n    ".$scalar;
    }
}
