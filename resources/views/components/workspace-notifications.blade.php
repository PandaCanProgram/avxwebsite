@php
    $notificationPrefix = auth()->user()->is_admin ? 'admin' : 'user';
    $notificationSummary = App\Models\WorkspaceNotification::summaryFor(auth()->user());
    $unreadCount = $notificationSummary['unreadCount'];
@endphp

<details class="workspace-notifications" data-workspace-notifications data-notifications-url="{{ route($notificationPrefix.'.notifications.index') }}" data-unread-count="{{ $unreadCount }}">
    <summary class="workspace-notification-bell" aria-label="Notifications, {{ $unreadCount }} unread" data-notification-bell aria-controls="workspace-notification-panel">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" stroke-linecap="round" stroke-linejoin="round"/></svg>
        <span class="workspace-notification-badge" data-notification-badge aria-hidden="true" @if (! $unreadCount) hidden @endif>{{ $unreadCount > 99 ? '99+' : $unreadCount }}</span>
    </summary>
    <section class="workspace-notification-panel" id="workspace-notification-panel" aria-label="Unread notifications">
        <div class="workspace-notification-heading"><h2>Notifications</h2><button type="button" class="workspace-notification-close" data-notification-close aria-label="Close notifications" hidden>&times;</button></div>
        <div data-notification-items class="workspace-notification-items">@include('partials.workspace-notification-items', $notificationSummary)</div>
        <form method="POST" action="{{ route($notificationPrefix.'.notifications.read-all') }}" data-notifications-read-all>
            @csrf
            <button type="submit" data-notifications-read-button @disabled(! $unreadCount)>Mark All as Read</button>
        </form>
        <p class="workspace-notification-status" data-notification-status role="status" aria-live="polite"></p>
    </section>
</details>
