<x-admin-shell :title="$jobOrder->reference()">
    <main id="main-content" class="admin-dashboard">
        <a class="admin-text-link admin-users-back" href="{{ route('user.job-orders.index') }}">&larr; Back to My Job Orders</a>
        <p class="admin-eyebrow">{{ $jobOrder->reference() }}</p>
        <h1>{{ $jobOrder->title }}</h1>
        <p class="admin-dashboard-intro">Assigned by {{ $jobOrder->creator->name }}.</p>
        <section class="admin-account-panel" aria-labelledby="job-instructions-title">
            <h2 id="job-instructions-title">Instructions</h2>
            <p class="admin-job-description">{{ $jobOrder->description }}</p>
            <dl class="admin-account-details">
                <div><dt>Started</dt><dd>{{ $jobOrder->created_at->copy()->timezone('Asia/Manila')->format('M j, Y') }}</dd></div>
                <div><dt>Due Date</dt><dd>{{ $jobOrder->due_date?->format('M j, Y') ?? 'No due date set' }}</dd></div>
                <div><dt>Assigned To</dt><dd>@foreach ($jobOrder->assignees as $member)<span class="admin-position-badge">{{ $member->name }}</span> @endforeach</dd></div>
            </dl>
        </section>
    </main>
</x-admin-shell>
