<?php

namespace App\Http\Controllers\Community;

use App\Enums\StudyGroupAuditAction;
use App\Http\Requests\Community\CommunityBodyRequest;
use App\Http\Requests\Community\CreateForumRequest;
use App\Http\Requests\Community\SendMessageRequest;
use App\Models\Announcement;
use App\Models\AuditLog;
use App\Models\Enrolment;
use App\Models\Forum;
use App\Models\Offering;
use App\Models\PrivateMessage;
use App\Models\StudyGroup;
use App\Services\Community\CommunityAudience;
use App\Services\Community\CommunityBoard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class BoardController
{
    public function __construct(private CommunityAudience $audience) {}

    public function show(Request $request, Offering $offering, CommunityBoard $board): Response
    {
        $members = $this->audience->members($offering->id);
        abort_unless((clone $members)->whereKey($request->user()->id)->exists(), 403);
        $teacher = $this->audience->teachers($offering->id)->whereKey($request->user()->id)->exists();
        $groups = $teacher ? StudyGroup::with('members:id,group_id,enrolment_id')
            ->where('offering_id', $offering->id)->orderBy('name')->get(['id', 'name']) : collect();
        $history = $teacher ? AuditLog::with('actor:id,full_name')
            ->where('action', StudyGroupAuditAction::Saved->value)
            ->whereIn('subject_key', $groups->map(fn (StudyGroup $team): string => AuditLog::subject($team)))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('subject_key') : collect();

        $forums = $this->audience->visibleForums(
            Forum::where('offering_id', $offering->id)->orderBy('title')->orderBy('id'),
            $request->user()->id,
        )->get(['id', 'title']);

        return Inertia::render('Community/Board', [
            'offering' => $offering->only('id', 'external_offering_id'),
            'canManage' => $teacher,
            'forums' => $forums->map->only(['id', 'title']),
            'groups' => $groups->map(fn (StudyGroup $team): array => [
                'id' => $team->id,
                'name' => $team->name,
                'members' => $team->members->map->only(['enrolment_id'])->all(),
                'history' => ($history[AuditLog::subject($team)] ?? collect())
                    ->map(fn (AuditLog $entry): array => [
                        'id' => $entry->id,
                        'occurred_at' => $entry->occurred_at->toIso8601String(),
                        'actor' => $entry->actor?->full_name ?? 'System',
                        'details' => $entry->details,
                    ])->values()->all(),
            ])->all(),
            'registrations' => $teacher ? Enrolment::with('student.user:id,full_name')
                ->where('offering_id', $offering->id)->where('status', 'registered')->get()->map(fn ($row) => [
                    'id' => $row->id, 'label' => $row->student->user?->full_name ?? $row->student->external_student_id,
                ]) : [],
            'members' => $members
                ->where('id', '!=', $request->user()->id)
                ->orderBy('full_name')
                ->get(['id', 'full_name']),
            'announcements' => $board->announcements($offering->id),
        ]);
    }

    public function forum(CreateForumRequest $request, Offering $offering): RedirectResponse
    {
        Forum::forceCreate($request->validated() + ['offering_id' => $offering->id]);

        return back();
    }

    public function announce(CommunityBodyRequest $request, Offering $offering): RedirectResponse
    {
        abort_unless($this->audience->teachers($offering->id)->whereKey($request->user()->id)->exists(), 403);
        DB::transaction(fn () => Announcement::forceCreate([
            'offering_id' => $offering->id,
            'author_id' => $request->user()->id,
            'title' => $request->title(),
            'body' => $request->body(),
            'published_at' => now(),
        ]));

        return back();
    }

    public function message(SendMessageRequest $request, Offering $offering): RedirectResponse
    {
        $members = $this->audience->members($offering->id);
        abort_unless((clone $members)->whereKey($request->user()->id)->exists(), 403);
        $recipient = $request->recipientId();
        abort_unless($members->whereKey($recipient)->exists() && $recipient !== $request->user()->id, 403);
        PrivateMessage::forceCreate([
            'sender_id' => $request->user()->id,
            'recipient_id' => $recipient,
            'body' => $request->body(),
            'sent_at' => now(),
        ]);

        return back();
    }
}
