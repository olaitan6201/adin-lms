<?php

/*
|--------------------------------------------------------------------------
| Assignment originality checking
|--------------------------------------------------------------------------
|
| One hand-in is compared with the other hand-ins of the same assignment. Two engines satisfy the
| same contract: the bundled `local` engine, which needs no credential and no network, and the
| `vendor` adapter, whose endpoint and key live in the `originality` block of config/services.php
| because they are third-party credentials.
|
| `vendor` states the operator's choice, so an unconfigured vendor is reported as `unsupported`
| rather than quietly falling back. `auto` is the choice for an installation that wants the paid
| engine when its credential is present and the local engine when it is not.
|
| A similarity score is evidence for a human marker. Nothing here feeds a grade, a penalty or any
| automatic decision.
|
*/

return [

    'engine' => env('ORIGINALITY_ENGINE', 'local'),

    // Word n-grams long enough to survive reworded connectives and short enough to catch a copied
    // sentence. Four is the value the local signature is calibrated to.
    'shingle_words' => max(2, (int) env('ORIGINALITY_SHINGLE_WORDS', 4)),

    // Signature width, and with it the resolution of the estimate: a score carries roughly
    // 1/sqrt(slots) relative error, so 64 slots is ±12%. Enough to triage a script for a person.
    'signature_slots' => max(16, min(256, (int) env('ORIGINALITY_SIGNATURE_SLOTS', 64))),

    // Two scripts shorter than this share too few n-grams for a score to mean anything; the pair is
    // reported as not comparable rather than as a low score.
    'minimum_words' => max(4, (int) env('ORIGINALITY_MINIMUM_WORDS', 20)),

    // Pairs below this percentage are not listed to the marker: a four-word coincidence in a long
    // cohort is noise, and noise trains a marker to ignore the panel.
    'reportable_percent' => max(1, min(100, (int) env('ORIGINALITY_REPORTABLE_PERCENT', 25))),

    // Bytes of extracted text compared per submission. Beyond the cap the tail is left out of the
    // signature and the report says so, instead of spending unbounded worker memory.
    'max_text_bytes' => max(1024, (int) env('ORIGINALITY_MAX_TEXT_BYTES', 400000)),

    // Attached files larger than this are never read into the worker. Their checksum still takes part
    // in exact-duplicate detection, which costs nothing.
    'max_file_bytes' => max(1024, (int) env('ORIGINALITY_MAX_FILE_BYTES', 8000000)),

    // How much of the matched wording a marker is shown per pair.
    'shared_phrases' => max(1, (int) env('ORIGINALITY_SHARED_PHRASES', 6)),

    'vendor' => [
        'documents_path' => env('ORIGINALITY_DOCUMENTS_PATH', '/v1/documents'),
        'compare_path' => env('ORIGINALITY_COMPARE_PATH', '/v1/compare'),
        'timeout' => max(1, (int) env('ORIGINALITY_VENDOR_TIMEOUT', 20)),
    ],

    // Webcam frames for a sitting whose lecturer armed them. The candidate is told the interval and the
    // retention before the camera runs, so these are promises, not tuning knobs: an interval under fifteen
    // seconds is a slideshow the desk will never watch, and a frame count beyond a few hours' worth is
    // storage no invigilation justifies.
    'proctoring' => [
        'interval_seconds' => max(15, min(900, (int) env('PROCTOR_INTERVAL_SECONDS', 120))),
        'retention_days' => max(1, min(365, (int) env('PROCTOR_RETENTION_DAYS', 30))),
        'max_frames' => max(1, min(600, (int) env('PROCTOR_MAX_FRAMES', 120))),
    ],

];
