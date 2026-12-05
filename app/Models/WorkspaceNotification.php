<?php

namespace App\Models;

use Database\Factories\WorkspaceNotificationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'message_group_id', 'group_message_id', 'job_order_id', 'read_at', 'created_at'])]
class WorkspaceNotification extends Model
{
    /** @use HasFactory<WorkspaceNotificationFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<MessageGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(MessageGroup::class, 'message_group_id');
    }

    /** @return BelongsTo<GroupMessage, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(GroupMessage::class, 'group_message_id');
    }

    /** @return BelongsTo<JobOrder, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class, 'job_order_id');
    }

    /** @return Builder<static> */
    public static function unreadFor(User $user): Builder
    {
        return static::where('user_id', $user->id)->whereNull('read_at')
            ->where(function (Builder $query) use ($user): void {
                $query->whereHas('group', function (Builder $query) use ($user): void {
                    if ($user->is_admin) {
                        $query->where('created_by', $user->id);
                    } else {
                        $query->whereHas('members', fn (Builder $query): Builder => $query->whereKey($user->id));
                    }
                });
                if (! $user->is_admin) {
                    $query->orWhereHas('job', fn (Builder $query): Builder => $query
                        ->whereHas('assignees', fn (Builder $query): Builder => $query->whereKey($user->id)));
                }
            });
    }

    /** @return array{unreadCount: int, notifications: Collection<int, WorkspaceNotification>} */
    public static function summaryFor(User $user): array
    {
        return [
            'unreadCount' => static::unreadFor($user)->count(),
            'notifications' => static::unreadFor($user)->with(['group.creator:id,name', 'group.recipient:id,name', 'message.sender:id,name', 'job:id,title'])
                ->orderByDesc('created_at')->orderByDesc('id')->limit(12)->get(),
        ];
    }

    public static function notifyMessage(GroupMessage $message): void
    {
        $group = $message->group;
        $recipients = $group->members()->where('users.id', '!=', $message->user_id)
            ->where(fn (Builder $query): Builder => $query->where('is_admin', false)->orWhere('users.id', $group->created_by))
            ->pluck('users.id');
        $now = now();
        $rows = $recipients->map(fn (int $id): array => [
            'user_id' => $id, 'message_group_id' => $group->id, 'group_message_id' => $message->id,
            'created_at' => $now, 'updated_at' => $now,
        ])->all();
        if ($rows !== []) {
            static::insert($rows);
        }
    }

    /** @param list<int|string> $userIds */
    public static function notifyAssignments(JobOrder $job, array $userIds): void
    {
        foreach (User::where('is_admin', false)->whereIn('id', $userIds)->pluck('id') as $id) {
            static::updateOrCreate(['user_id' => $id, 'job_order_id' => $job->id], [
                'read_at' => null, 'created_at' => now(),
            ]);
        }
    }

    public static function markMessagesViewed(User $user, MessageGroup $group, int $throughId): void
    {
        static::where('user_id', $user->id)->where('message_group_id', $group->id)
            ->where('group_message_id', '<=', $throughId)->whereNull('read_at')->update(['read_at' => now()]);
    }

    public function targetUrl(User $viewer): string
    {
        $prefix = $viewer->is_admin ? 'admin' : 'user';

        return $this->job_order_id ? route('user.job-orders.show', $this->job_order_id)
            : route($prefix.'.messages.show', $this->message_group_id);
    }
}
