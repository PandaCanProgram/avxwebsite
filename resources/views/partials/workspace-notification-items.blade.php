@forelse ($notifications as $notification)
    <a class="workspace-notification-link" href="{{ $notification->targetUrl(auth()->user()) }}">
        <span class="workspace-notification-icon" aria-hidden="true">
            @if ($notification->job_order_id)
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 9h6m-6 4h6m-6 4h4"/></svg>
            @else
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 11.5a8.5 8.5 0 0 1-8.5 8.5H4l-2 2v-8.5A8.5 8.5 0 0 1 10.5 5H13a8 8 0 0 1 8 6.5Z"/><path d="M7 11h9M7 15h6"/></svg>
            @endif
        </span>
        <span class="workspace-notification-copy">
            @if ($notification->job_order_id)
                <strong>Job Order Assigned</strong><span>{{ $notification->job->title }}</span>
            @else
                <strong>{{ $notification->message->sender->name }} sent a message</strong><span>{{ $notification->group->displayName(auth()->user()) }}</span><small>{{ Str::limit($notification->message->body, 90) }}</small>
            @endif
            <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->diffForHumans() }}</time>
        </span>
        <span class="workspace-notification-dot" aria-label="Unread"></span>
    </a>
@empty
    <div class="workspace-notification-empty"><strong>You're All Caught Up</strong><p>No unread notifications.</p></div>
@endforelse
@if ($unreadCount > $notifications->count())<p class="workspace-notification-more">Showing the latest {{ $notifications->count() }} of {{ $unreadCount }} unread notifications.</p>@endif
