<?php

/*
| The institutional e-portal publishes a database of read-only views that project its own
| academic tables into this LMS's vocabulary. This file owns that inbound feed: which connection
| carries it, the schema the views are published in, and where a developer keeps the reference
| dumps. Nothing here is needed to boot the LMS.
|
| There is no separate switch. Credentials are the switch, plus one approval: a connection with a
| database, an account of its own and a named published view database is a feed the reader can open, and
| any installation without them simply has no feed.
*/

return [
    // The name in config/database.php connections. Tests point it at a local stand-in.
    'connection' => env('PORTAL_CONNECTION', 'portal'),

    // The one published-view database this installation will read. It is named separately from
    // PORTAL_DATABASE on purpose: the two must agree before {@see \App\Services\Portal\PortalFeedBoundary}
    // lets a read open, so pointing the feed at the portal's own base schema becomes a deliberate act an
    // officer has to take twice rather than one edited line. Nothing is filled in here for any institution,
    // because a shipped name is a default someone mistakes for an approval — the value a DBA was asked to
    // grant SELECT on is the value written here.
    'view_database' => env('PORTAL_VIEW_DATABASE') ?: null,

    // Where the published view dumps live for the publisher handoff, which is the only thing that still
    // builds a reference copy. The dumps carry real personal data and are gitignored; nothing under here
    // is ever committed.
    'dump_directory' => env('PORTAL_DUMP_DIRECTORY', database_path('portal/dumps')),

    // The only host the feed will ask for a published file from. The file view carries a full download URL, and
    // a feed that followed wherever that link pointed could be sent at any address the portal invented, so the
    // link is read as a path on this host and nowhere else. It is an allow-list rather than a switch: unset, the
    // photographs the portal publishes are reported as staying in the portal, and every other view still loads.
    'media_host' => env('PORTAL_MEDIA_HOST') ?: null,

    // How this installation reads the portal's role wording. The assignment view answers in the portal's own
    // vocabulary and the LMS catalogue is a closed enum, so the bridge is a person's, written once per role:
    // several portal names may share one case, and a name missing here is reported as the gap rather than
    // guessed at, because a guess decides what authority an officer is being handed. A portal word that already
    // names a case needs no line. Each translation is many-to-one on purpose, so the reported claim carries both
    // names and an officer sees the coarser one before running the grant.
    //
    // The advisorship word is deliberately absent: it is not a role these registers grant over but a list of the
    // units a programme carries, which {@see \App\Services\Portal\PortalAdviserHandover} reads that way. A line
    // here would hand institutional authority for a teaching assignment.
    'role_codes' => [
        'registry' => 'registrar',
        'admin' => 'institutional_admin',
        'bursary' => 'institutional_admin',
    ],

    // The code of the department these registers keep for institution-wide general studies. The course view
    // answers a unit with one owning department, which for a unit several programmes carry is whichever code
    // sorts first rather than the school that teaches it. Naming a record here gives those shared units that
    // owner; the feed never creates it, and an unset value leaves every course with the owner the view says.
    // A line present but blank says the same thing as no line, so an installation that uncomments the
    // example without filling it in keeps the owners the view gives.
    'general_studies_department' => env('PORTAL_GENERAL_STUDIES_DEPARTMENT') ?: null,

    // The code of the specialization these registers approve as a programme's general track. The pathway view
    // carries a specialization code for some pathways only, while an academic pathway cannot be recorded without
    // one, so a pathway published without a code is landed on the track named here — under the school that owns
    // the programme, because a track belongs to a school. Naming a record here does not create it: a school that
    // holds no such track has its pathway reported and left out until an officer approves one, and an unset
    // value leaves every pathway published without a code unplaced. A line present but blank is no line.
    'general_track' => env('PORTAL_GENERAL_TRACK') ?: null,

    // The unattended nightly load, which is an operator's decision rather than a consequence of having
    // credentials. No window means no schedule at all: a DBA finishing a grant must not start dialling the
    // portal at 00:00, and an installation that reads the feed by hand has nothing to apologise for.
    //
    // `at` is a 24-hour clock time ("02:30"); a value that is not one is refused out loud, because a cron line
    // built from prose never matches and a nightly feed that quietly stopped is the last thing anyone notices.
    // `actor` is the account the run files its reconciliation trail under — who authorised the load, not what it
    // may write. `registrar` is the account whose registrar authority the placement handover queues its reviews
    // under; the handover refuses to run without one, so leaving it blank means hydration alone rather than a
    // task that fails every night. Both are checked by their command, not here.
    'sync' => [
        'at' => env('PORTAL_SYNC_AT') ?: null,
        'actor' => env('PORTAL_SYNC_ACTOR') ?: null,
        'registrar' => env('PORTAL_SYNC_REGISTRAR') ?: null,
    ],
];
