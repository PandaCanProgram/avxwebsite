<?php

namespace Database\Factories;

use App\Models\GroupMessage;
use App\Models\JobOrder;
use App\Models\User;
use App\Models\WorkspaceNotification;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkspaceNotification> */
class WorkspaceNotificationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'job_order_id' => JobOrder::factory(), 'read_at' => null];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (WorkspaceNotification $notification): void {
            if ($notification->job_order_id) {
                $notification->job->assignees()->syncWithoutDetaching([$notification->user_id]);
            } else {
                $notification->group->members()->syncWithoutDetaching([$notification->user_id]);
            }
        });
    }

    public function forMessage(GroupMessage $message): static
    {
        return $this->state(['job_order_id' => null, 'message_group_id' => $message->message_group_id, 'group_message_id' => $message->id]);
    }
}
