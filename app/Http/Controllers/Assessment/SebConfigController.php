<?php

namespace App\Http\Controllers\Assessment;

use App\Models\Accommodation;
use App\Models\Examination;
use App\Policies\AssessmentItemPolicy;
use App\Services\Assessment\SebConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * The two doors that hand a sitting's Safe Exam Browser configuration to someone.
 *
 * Both doors pour the same bytes: the file is generated from the stored policy rather than kept on disk, so
 * what a lecturer downloads before the sitting is what a candidate is handed during it, and changing the
 * conditions changes the file. Neither door is gated by the SEB middleware — a candidate who has not opened
 * the browser yet cannot present a header only that browser builds.
 *
 * Nothing secret travels in the file either way — the seal keeps a hall's conditions off a curious screen, it is
 * not the access control — so the candidate door is gated on admission and on the window rather than on a URL
 * nobody else can guess or a certificate nobody else holds.
 */
class SebConfigController
{
    public function __construct(private readonly AssessmentItemPolicy $access) {}

    /** The candidate door: their own sitting, while their window is open, and to nobody else. */
    public function config(Request $request, Examination $exam): Response
    {
        $this->sittable($request, $exam);

        return $this->download($exam);
    }

    /** The staff door: the same file, before the sitting, behind the permission that reads the conditions. */
    public function desk(Request $request, Examination $exam): Response
    {
        abort_unless(Gate::allows('mark', $exam->item), 403);

        return $this->download($exam);
    }

    /**
     * The learner must be registered on the offering, and the sitting must be inside their window — the same
     * accommodation override `StartAttempt` honours. Outside either, the file is simply not there.
     */
    private function sittable(Request $request, Examination $exam): void
    {
        $user = $request->user();
        abort_if($user === null, 403);
        $learner = $this->access->learner($user, $exam->item->gradebook->offering_id)->firstOrFail();
        $rules = Accommodation::where('exam_id', $exam->id)->where('enrolment_id', $learner->id)->first()?->overrides ?? [];
        $opens = Carbon::parse($rules['opens_at'] ?? $exam->opens_at);
        $closes = Carbon::parse($rules['closes_at'] ?? $exam->closes_at);

        abort_unless(now()->gte($opens) && now()->lt($closes), 404, 'This sitting is not open.');
    }

    /** The settings file, named for its sitting and never cached: the policy can change between two loads. */
    private function download(Examination $exam): Response
    {
        return response(SebConfig::file($exam), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.SebConfig::filename($exam).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
