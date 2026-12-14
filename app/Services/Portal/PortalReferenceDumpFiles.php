<?php

namespace App\Services\Portal;

use RuntimeException;

/**
 * The exported portal dumps on a developer's machine, found however the person holding them left them.
 *
 * A dump is either the file the portal published, sitting in `portal.dump_directory` under the name it arrived
 * with, or a path someone passes because they keep their extracts elsewhere. An archive is unpacked into a
 * private temporary directory rather than next to the dump, so a zip holding more than one script cannot be
 * mistaken for the one that was asked for, and neither case is ever written to: the loader reads the file, it
 * does not arrange it.
 */
final class PortalReferenceDumpFiles
{
    /**
     * @param  string  $option  what the load command calls this dump, so a refusal names the flag to use
     * @param  string  $stem  the name the portal published the extract under
     * @return string the readable .sql file the dump resolves to
     */
    public function find(?string $path, string $option, string $stem): string
    {
        $default = rtrim((string) config('portal.dump_directory'), '/').'/myyoujmp_'.$stem.'.sql';
        $candidate = $this->expand($path ?? $default);
        if (str_ends_with($candidate, '.zip')) {
            $candidate = $this->unpack($candidate, $option, $stem);
        }

        if (! is_file($candidate) || ! is_readable($candidate)) {
            throw new RuntimeException(
                "No {$option} dump at {$candidate}. Pass --{$option}=/path/to/myyoujmp_{$stem}.sql or put it in the portal dump directory."
            );
        }

        return $candidate;
    }

    private function expand(string $path): string
    {
        if (! str_starts_with($path, '~')) {
            return $path;
        }

        return (string) (getenv('HOME') ?: getcwd()).substr($path, 1);
    }

    private function unpack(string $zip, string $option, string $stem): string
    {
        if (! is_file($zip)) {
            throw new RuntimeException("No {$option} dump archive at {$zip}. Pass --{$option}=/path/to/myyoujmp_{$stem}.sql.zip.");
        }

        $target = sys_get_temp_dir().'/portal-'.$option.'-'.getmypid();
        $result = PortalReferenceMysql::runExternal(['unzip', '-o', '-q', $zip, '-d', $target]);
        if ($result !== '') {
            throw new RuntimeException("The {$option} archive could not be unpacked: {$result}");
        }

        $found = glob($target.'/*.sql') ?: [];

        return $found[0] ?? throw new RuntimeException("The {$option} archive holds no .sql file.");
    }
}
