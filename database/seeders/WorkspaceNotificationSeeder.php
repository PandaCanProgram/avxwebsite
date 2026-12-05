<?php

namespace Database\Seeders;

use App\Models\MessageGroup;
use App\Models\WorkspaceNotification;
use Illuminate\Database\Seeder;

class WorkspaceNotificationSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }
        $group = MessageGroup::where('name', 'Sample team chat')->first();
        $message = $group?->messages()->first();
        $recipient = $group?->members()->where('is_admin', false)->first();
        if ($message && $recipient && $recipient->id !== $message->user_id
            && ! WorkspaceNotification::where('user_id', $recipient->id)->where('group_message_id', $message->id)->exists()) {
            WorkspaceNotification::factory()->forMessage($message)->for($recipient)->create();
        }
    }
}
