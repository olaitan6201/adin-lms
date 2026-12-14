<?php

/*
| The institutional e-portal publishes a database of read-only views that project its own
| academic tables into this LMS's vocabulary. This file owns that inbound feed: which connection
| carries it, the schema the views are published in, and where a developer keeps the reference
| dumps. Nothing here is needed to boot the LMS.
|
| There is no separate switch. Credentials are the switch: a connection with a database and an
| account is a feed the reader can open, and any installation without them simply has no feed.
*/

return [
    // The name in config/database.php connections. Tests point it at a local stand-in.
    'connection' => env('PORTAL_CONNECTION', 'portal'),

    // The published views are the whole feed: every read this integration makes is an unqualified
    // select against this schema, which is the connection's database. The name is kept separately
    // because the developer loader rewrites a dumped view script to point at it, not at wherever the
    // portal vendor happened to build it. Whatever base tables the views select from belong to the
    // portal and are never addressed from here.
    'view_schema' => env('PORTAL_VIEW_SCHEMA', env('PORTAL_DATABASE', 'myyoujmp_portalro')),

    // Where portal:load-reference looks when no dump path is given. The dumps carry real personal
    // data and are gitignored; nothing under here is ever committed.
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
];
