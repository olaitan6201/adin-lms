<?php

namespace App\Enums;

/**
 * Formats the delivery desk can move teaching structure and enrolments in and out with.
 * The value doubles as the {format} segment of the course exchange export route, so the
 * package cases match CoursePackageFormat exactly.
 */
enum DeliveryPortabilityFormat: string
{
    case RosterFeed = 'roster-feed';
    case ScormPackage = 'scorm';
    case NativePackage = 'native';
    case StructureCopy = 'structure-copy';
    case CommonCartridge = 'common-cartridge';
    case MoodleBackup = 'moodle-backup';

    public function support(): PortabilitySupport
    {
        return match ($this) {
            self::RosterFeed, self::ScormPackage, self::NativePackage, self::StructureCopy => PortabilitySupport::Implemented,
            self::MoodleBackup => PortabilitySupport::Planned,
            self::CommonCartridge => PortabilitySupport::Absent,
        };
    }

    /** The desk action that carries this format: a roster upload, an export download or a structure copy. */
    public function operation(): ?string
    {
        return match ($this) {
            self::RosterFeed => 'import',
            self::ScormPackage, self::NativePackage => 'export',
            self::StructureCopy => 'copy',
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::RosterFeed => 'Registrar roster feed (CSV)',
            self::ScormPackage => 'SCORM 1.2 / 2004 package',
            self::NativePackage => 'Native course package',
            self::StructureCopy => 'Structure copy without grades',
            self::CommonCartridge => 'IMS Common Cartridge export',
            self::MoodleBackup => 'Moodle backup and restore',
        };
    }

    /**
     * What has actually been checked for this format in this build, worded so the register never
     * claims a verification it does not have: an absent format is reported as having no path.
     */
    public function verification(): string
    {
        if ($this->support() !== PortabilitySupport::Implemented) {
            return $this->support() === PortabilitySupport::Planned ? 'Versions to be verified' : 'No path in this build';
        }

        return match ($this->operation()) {
            'export' => 'Export and import implemented',
            'import' => 'Reconciled by feed revision',
            default => 'Grades and registrations excluded',
        };
    }
}
