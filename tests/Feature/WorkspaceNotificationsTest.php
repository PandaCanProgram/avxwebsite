<?php

namespace Tests\Feature;

use App\Models\GroupMessage;
use App\Models\JobOrder;
use App\Models\MessageGroup;
use App\Models\User;
use App\Models\WorkspaceNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class WorkspaceNotificationsTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['admin'])]
    #[TestWith(['user'])]
    public function test_notification_routes_require_the_correct_signed_in_role(string $prefix): void
    {
        $this->get(route($prefix.'.notifications.index'))->assertRedirect(route($prefix.'.login'));
        $this->post(route($prefix.'.notifications.read-all'))->assertRedirect(route($prefix.'.login'));
        $wrongRole = User::factory()->create(['is_admin' => $prefix === 'user']);
        $this->actingAs($wrongRole)->get(route($prefix.'.notifications.index'))->assertForbidden();
        $this->post(route($prefix.'.notifications.read-all'))->assertForbidden();
    }

    public function test_incoming_messages_notify_current_members_but_never_the_sender_or_other_admins(): void
    {
        $group = MessageGroup::factory()->withMembers(2)->create();
        $owner = $group->creator;
        $members = $group->members->where('is_admin', false)->values();
        $otherAdmin = User::factory()->administrator()->create();
        $otherUser = User::factory()->create();
        $details = ['body' => 'A project update', 'client_id' => (string) Str::uuid()];
        $this->actingAs($owner)->postJson(route('admin.messages.send', $group), $details)->assertOk();
        $this->postJson(route('admin.messages.send', $group), $details)->assertOk();
        $this->assertDatabaseCount('workspace_notifications', 2);
        $this->assertSame(0, WorkspaceNotification::unreadFor($owner)->count());
        $this->assertSame(0, WorkspaceNotification::unreadFor($otherAdmin)->count());
        $this->assertSame(0, WorkspaceNotification::unreadFor($otherUser)->count());
        foreach ($members as $member) {
            $this->assertSame(1, WorkspaceNotification::unreadFor($member)->count());
        }
        $this->actingAs($members[0])->postJson(route('user.messages.send', $group), [
            'body' => 'Member reply', 'client_id' => (string) Str::uuid(),
        ])->assertOk();
        $this->assertSame(1, WorkspaceNotification::unreadFor($owner)->count());
        $this->assertSame(1, WorkspaceNotification::unreadFor($members[0])->count());
        $this->assertSame(2, WorkspaceNotification::unreadFor($members[1])->count());
    }

    public function test_private_message_alerts_go_to_the_recipient_and_replies_notify_the_admin(): void
    {
        $group = MessageGroup::factory()->direct()->create();
        $this->actingAs($group->creator)->postJson(route('admin.messages.send', $group), [
            'body' => 'Private update', 'client_id' => (string) Str::uuid(),
        ])->assertOk();
        $this->actingAs($group->recipient)->getJson(route('user.notifications.index'))->assertOk()->assertJsonPath('count', 1)
            ->assertSee('Private update');
        $this->postJson(route('user.messages.send', $group), ['body' => 'Private reply', 'client_id' => (string) Str::uuid()])->assertOk();
        $this->actingAs($group->creator)->getJson(route('admin.notifications.index'))->assertOk()->assertJsonPath('count', 1)
            ->assertSee('Private reply');
    }

    public function test_only_new_job_assignees_are_notified_and_reassignment_creates_a_new_unread_alert(): void
    {
        $admin = User::factory()->administrator()->create();
        $members = User::factory()->count(3)->create();
        $details = ['title' => 'Build the dashboard', 'description' => 'Follow the approved design.', 'assignees' => [$members[0]->id, $members[1]->id]];
        $this->actingAs($admin)->post(route('admin.job-orders.store'), $details)->assertSessionHasNoErrors();
        $job = JobOrder::sole();
        $this->assertDatabaseCount('workspace_notifications', 2);
        $this->assertSame(0, WorkspaceNotification::unreadFor($admin)->count());
        $this->actingAs($members[0])->get(route('user.job-orders.show', $job))->assertOk();
        $this->assertSame(0, WorkspaceNotification::unreadFor($members[0])->count());
        $this->assertSame(1, WorkspaceNotification::unreadFor($members[1])->count());
        $details['assignees'] = [$members[1]->id, $members[2]->id];
        $this->actingAs($admin)->patch(route('admin.job-orders.update', $job), $details)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workspace_notifications', 3);
        $this->assertSame(0, WorkspaceNotification::unreadFor($members[0])->count());
        $this->assertSame(1, WorkspaceNotification::unreadFor($members[2])->count());
        $this->patch(route('admin.job-orders.update', $job), $details)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('workspace_notifications', 3);
        $details['assignees'][] = $members[0]->id;
        $this->patch(route('admin.job-orders.update', $job), $details)->assertSessionHasNoErrors();
        $this->assertSame(1, WorkspaceNotification::unreadFor($members[0])->count());
        $this->assertDatabaseCount('workspace_notifications', 3);
    }

    public function test_opening_a_conversation_marks_only_its_delivered_messages_as_viewed(): void
    {
        $member = User::factory()->create();
        $message = GroupMessage::factory()->create();
        $otherMessage = GroupMessage::factory()->create();
        WorkspaceNotification::factory()->forMessage($message)->for($member)->create();
        WorkspaceNotification::factory()->forMessage($otherMessage)->for($member)->create();
        $this->actingAs($member)->get(route('user.messages.index'))->assertOk();
        $this->assertSame(2, WorkspaceNotification::unreadFor($member)->count());
        $this->get(route('user.messages.show', $message->group))->assertOk();
        $this->assertSame(1, WorkspaceNotification::unreadFor($member)->count());
        $this->assertNotNull(WorkspaceNotification::where('group_message_id', $message->id)->sole()->read_at);
        $this->assertNull(WorkspaceNotification::where('group_message_id', $otherMessage->id)->sole()->read_at);
    }

    public function test_chat_polling_keeps_messages_unread_until_the_client_acknowledges_viewing_them(): void
    {
        $member = User::factory()->create();
        $group = MessageGroup::factory()->hasAttached($member, [], 'members')->create();
        $messages = GroupMessage::factory()->count(2)->for($group, 'group')->create();
        foreach ($messages as $message) {
            WorkspaceNotification::factory()->forMessage($message)->for($member)->create();
        }
        $this->actingAs($member)->getJson(route('user.messages.feed', [$group, 'after' => 0]))->assertOk();
        $this->assertSame(2, WorkspaceNotification::unreadFor($member)->count());
        $this->postJson(route('user.messages.read', $group), ['through_id' => $messages[0]->id])->assertOk();
        $this->assertSame(1, WorkspaceNotification::unreadFor($member)->count());
        $this->postJson(route('user.messages.read', $group), ['through_id' => $messages[1]->id])->assertOk();
        $this->assertSame(0, WorkspaceNotification::unreadFor($member)->count());
    }

    public function test_an_admin_can_acknowledge_their_own_conversation_but_cannot_read_another_admins_alerts(): void
    {
        $group = MessageGroup::factory()->withMembers()->create();
        $sender = $group->members->firstWhere('is_admin', false);
        $this->actingAs($sender)->postJson(route('user.messages.send', $group), ['body' => 'Update', 'client_id' => (string) Str::uuid()])->assertOk();
        $message = GroupMessage::sole();
        $this->actingAs(User::factory()->administrator()->create())->postJson(route('admin.messages.read', $group), ['through_id' => $message->id])->assertForbidden();
        $this->assertSame(1, WorkspaceNotification::unreadFor($group->creator)->count());
        $this->actingAs($group->creator)->postJson(route('admin.messages.read', $group), ['through_id' => $message->id])->assertOk();
        $this->assertSame(0, WorkspaceNotification::unreadFor($group->creator)->count());
    }

    public function test_read_acknowledgements_reject_foreign_messages_and_unauthorized_members(): void
    {
        $member = User::factory()->create();
        $group = MessageGroup::factory()->hasAttached($member, [], 'members')->create();
        $foreignMessage = GroupMessage::factory()->create();
        $this->actingAs($member)->postJson(route('user.messages.read', $group), ['through_id' => $foreignMessage->id])
            ->assertUnprocessable()->assertJsonValidationErrors('through_id');
        $this->postJson(route('user.messages.read', $foreignMessage->group), ['through_id' => $foreignMessage->id])->assertForbidden();
    }

    public function test_removing_access_hides_notification_counts_previews_and_links(): void
    {
        $member = User::factory()->create();
        $message = GroupMessage::factory()->create(['body' => 'Confidential project message']);
        $messageNotification = WorkspaceNotification::factory()->forMessage($message)->for($member)->create();
        $jobNotification = WorkspaceNotification::factory()->for($member)->create();
        $message->group->members()->detach($member);
        $jobNotification->job->assignees()->detach($member);
        $this->actingAs($member)->getJson(route('user.notifications.index'))->assertOk()->assertJsonPath('count', 0)
            ->assertDontSee('Confidential project message')->assertDontSee($jobNotification->job->title);
        $this->get(route('user.job-orders.show', $jobNotification->job))->assertForbidden();
        $this->assertNull($jobNotification->fresh()->read_at);
        $this->assertNull($messageNotification->fresh()->read_at);
    }

    public function test_removed_group_members_do_not_get_old_unread_alerts_when_added_back(): void
    {
        $member = User::factory()->create();
        $message = GroupMessage::factory()->create();
        $notification = WorkspaceNotification::factory()->forMessage($message)->for($member)->create();
        $this->actingAs($message->group->creator)->patch(route('admin.messages.update', $message->group), [
            'name' => $message->group->name, 'members' => [],
        ])->assertSessionHasNoErrors();
        $this->patch(route('admin.messages.update', $message->group), ['name' => $message->group->name, 'members' => [$member->id]])
            ->assertSessionHasNoErrors();
        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertSame(0, WorkspaceNotification::unreadFor($member)->count());
    }

    public function test_mark_all_read_affects_only_the_signed_in_account(): void
    {
        $member = User::factory()->create();
        $own = WorkspaceNotification::factory()->for($member)->create();
        $other = WorkspaceNotification::factory()->create();
        $this->actingAs($member)->postJson(route('user.notifications.read-all'), ['user_id' => $other->user_id])
            ->assertOk()->assertJsonPath('count', 0);
        $this->assertNotNull($own->fresh()->read_at);
        $this->assertNull($other->fresh()->read_at);
    }

    public function test_notification_bell_shows_the_unread_count_and_target_link_then_clears_after_viewing(): void
    {
        $notification = WorkspaceNotification::factory()->create();
        $this->actingAs($notification->user)->get(route('user.job-orders.index'))->assertOk()
            ->assertSee('data-workspace-notifications', false)->assertSee('Notifications, 1 unread')
            ->assertSee(route('user.job-orders.show', $notification->job), false);
        $this->assertNull($notification->fresh()->read_at);
        $this->get(route('user.job-orders.show', $notification->job))->assertOk()->assertSee('Notifications, 0 unread');
    }

    public function test_unread_list_is_bounded_but_the_badge_counts_every_unread_notification(): void
    {
        $member = User::factory()->create();
        WorkspaceNotification::factory()->count(14)->for($member)->create();
        $response = $this->actingAs($member)->getJson(route('user.notifications.index'))->assertOk()->assertJsonPath('count', 14);
        $this->assertSame(12, substr_count($response->json('html'), 'class="workspace-notification-link"'));
    }

    public function test_notification_content_is_escaped(): void
    {
        $message = GroupMessage::factory()->create(['body' => '<script>alert(1)</script>']);
        $notification = WorkspaceNotification::factory()->forMessage($message)->create();
        $response = $this->actingAs($notification->user)->getJson(route('user.notifications.index'))->assertOk();
        $this->assertStringNotContainsString($message->body, $response->json('html'));
        $this->assertStringContainsString(e($message->body), $response->json('html'));
    }
}
