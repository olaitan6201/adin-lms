<?php

namespace App\Http\Controllers\Settings;

use App\Enums\NotificationAuditAction;
use App\Enums\PermissionCode;
use App\Http\Requests\Admin\Settings\UpdateNotificationPreferencesRequest;
use App\Models\AuditLog;
use App\Services\Authority\ScopedAuthority;
use App\Services\Notifications\NotificationDeskPage;
use App\Services\Notifications\NotificationPreferences;
use App\Services\Notifications\SignedInDevices;
use App\Services\Notifications\TestNotice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The notification settings desk: per-family channels and digest, quiet hours and
 * the sessions this account is signed in on. The admin and guardian workspaces
 * both mount it; every redirect returns to the desk of the route that served it.
 */
final class NotificationSettingsController
{
    private const COPY = [
        'saved' => 'Notification preferences saved to your account',
        'sent' => 'Test notification sent to',
        'queued' => 'Test notification queued for',
        'muted' => 'No test delivery was created because the email channel is muted on this account',
        'signedOut' => 'Signed out other devices. They must sign in again.',
        'noneSignedOut' => 'No other device is signed in to this account.',
    ];

    public function __construct(private NotificationDeskPage $page) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Settings/Notifications', $this->page->read($request));
    }

    public function update(
        UpdateNotificationPreferencesRequest $request,
        NotificationPreferences $preferences,
    ): RedirectResponse {
        $preferences->save($request->user(), $request->categories(), $request->switches());
        $this->audit($request, NotificationAuditAction::PreferencesSaved);

        return $this->desk($request, self::COPY['saved']);
    }

    public function test(Request $request, TestNotice $notice): RedirectResponse
    {
        $result = $notice->send($request->user());
        $this->audit($request, NotificationAuditAction::TestQueued, $result);

        return $this->desk($request, $result['status'] === 'muted'
            ? self::COPY['muted']
            : self::COPY[$result['status']].' '.$result['address'].'.');
    }

    public function destroyDevices(
        Request $request,
        ScopedAuthority $authority,
        SignedInDevices $devices,
    ): RedirectResponse {
        abort_unless($authority->institutionAllows($request->user(), PermissionCode::OperationsManage), 403);
        $count = $devices->signOutOthers($request->user(), $request);
        $this->audit($request, NotificationAuditAction::DevicesSignedOut, ['sessions' => $count]);

        return $this->desk($request, $count > 0 ? self::COPY['signedOut'] : self::COPY['noneSignedOut']);
    }

    private function desk(Request $request, string $status): RedirectResponse
    {
        $name = Str::beforeLast((string) $request->route()?->getName(), '.');

        return redirect()->route($name.'.index')->with('status', $status);
    }

    /** @param array<string, mixed> $details */
    private function audit(Request $request, NotificationAuditAction $action, array $details = []): void
    {
        AuditLog::forceCreate([
            'actor_id' => $request->user()->id,
            'subject_key' => AuditLog::subject($request->user()),
            'action' => $action->value,
            'occurred_at' => now(),
            'details' => $details === [] ? null : $details,
        ]);
    }
}
