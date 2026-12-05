<?php

namespace App\Http\Controllers;

use App\Models\MessageGroup;
use App\Models\WorkspaceNotification;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WorkspaceNotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $summary = WorkspaceNotification::summaryFor($request->user());

        return response()->json([
            'count' => $summary['unreadCount'],
            'html' => view('partials.workspace-notification-items', $summary)->render(),
        ]);
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        WorkspaceNotification::unreadFor($request->user())->update(['read_at' => now()]);

        return $request->expectsJson() ? $this->index($request)
            : redirect()->route($request->user()->is_admin ? 'admin.dashboard' : 'user.dashboard');
    }

    public function readMessages(Request $request, MessageGroup $group): JsonResponse
    {
        abort_unless($group->canAccess($request->user()), 403);
        $data = $request->validate([
            'through_id' => ['required', 'integer', 'min:1', Rule::exists('group_messages', 'id')
                ->where(fn (Builder $query): Builder => $query->where('message_group_id', $group->id))],
        ]);
        WorkspaceNotification::markMessagesViewed($request->user(), $group, (int) $data['through_id']);

        return response()->json(['read_through' => (int) $data['through_id']]);
    }
}
