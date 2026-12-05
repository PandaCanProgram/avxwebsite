<?php

namespace Tests\Feature;

use App\Models\GroupMessage;
use App\Models\JobOrder;
use App\Models\MessageGroup;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Foundation\ArrayMaintenanceMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class UserWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_pages_offer_admin_and_user_choices_with_the_correct_form_target(): void
    {
        foreach (['admin', 'user'] as $workspace) {
            $response = $this->get(route($workspace.'.login'))->assertOk()
                ->assertSee(route($workspace.'.login.store'), false)->assertSee('Sign-in type')
                ->assertSee('data-admin-password-toggle', false);
            $document = new DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $this->assertCount(1, $xpath->query('//nav[@aria-label="Sign-in type"]/a[@aria-current="page" and @href="'.route($workspace.'.login').'"]'));
        }
    }

    public function test_user_sign_in_uses_the_existing_team_account_and_rotates_the_session(): void
    {
        $member = User::factory()->create(['position' => 'Software', 'password' => 'Member123']);
        $this->withSession(['marker' => 'value']);
        $oldSession = $this->app['session']->getId();
        $this->post(route('user.login.store'), ['email' => ' '.strtoupper($member->email).' ', 'password' => 'Member123'])
            ->assertSessionHasNoErrors()->assertRedirect(route('user.dashboard'));
        $this->assertAuthenticatedAs($member);
        $this->assertNotSame($oldSession, $this->app['session']->getId());
        $this->get(route('user.dashboard'))->assertOk()->assertSee('Team Workspace')->assertSee($member->email)
            ->assertSee('Software')->assertDontSee('User Roles')->assertDontSee('Create Job Order')
            ->assertDontSee('website availability')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get(route('admin.login'))->assertRedirect(route('user.dashboard'));
        $this->get(route('user.login'))->assertRedirect(route('user.dashboard'));
    }

    public function test_sign_in_type_cannot_be_spoofed_and_wrong_mode_does_not_authenticate(): void
    {
        $admin = User::factory()->administrator()->create(['password' => 'AdminPassword123']);
        $member = User::factory()->create(['password' => 'Member123']);
        $this->postJson(route('user.login.store'), ['email' => $admin->email, 'password' => 'AdminPassword123', 'is_admin' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(route('admin.login.store'), ['email' => $member->email, 'password' => 'Member123', 'is_admin' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_failed_user_login_retains_the_user_mode_without_flashing_passwords(): void
    {
        $this->post(route('user.login.store'), ['email' => 'unknown@example.test', 'password' => 'EnteredValue123'])
            ->assertRedirect(route('user.login'))->assertSessionHasErrors('email')->assertSessionMissing('_old_input.password');
    }

    public function test_user_sign_in_rate_limit_blocks_even_valid_credentials_until_it_expires(): void
    {
        $member = User::factory()->create(['password' => 'Member123']);
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('user.login.store'), ['email' => $member->email, 'password' => 'wrong'])->assertUnprocessable();
        }
        $response = $this->postJson(route('user.login.store'), ['email' => $member->email, 'password' => 'Member123'])->assertUnprocessable();
        $this->assertStringContainsString('Too many sign-in attempts', $response->json('errors.email.0'));
        $this->assertGuest();
        $this->travel(61)->seconds();
        $this->post(route('user.login.store'), ['email' => $member->email, 'password' => 'Member123'])->assertRedirect(route('user.dashboard'));
    }

    #[TestWith(['admin.dashboard'])]
    #[TestWith(['user.dashboard'])]
    public function test_login_does_not_redirect_into_another_roles_workspace(string $intendedRoute): void
    {
        $member = User::factory()->create(['password' => 'Member123']);
        $this->withSession(['url.intended' => route($intendedRoute)])->post(route('user.login.store'), [
            'email' => $member->email, 'password' => 'Member123',
        ])->assertRedirect(route('user.dashboard'));
    }

    public function test_a_user_can_return_to_an_intended_assigned_job_after_sign_in(): void
    {
        $member = User::factory()->create(['password' => 'Member123']);
        $job = JobOrder::factory()->hasAttached($member, [], 'assignees')->create();
        $this->withSession(['url.intended' => route('user.job-orders.show', $job)])->post(route('user.login.store'), [
            'email' => $member->email, 'password' => 'Member123',
        ])->assertRedirect(route('user.job-orders.show', $job));
    }

    #[TestWith(['user.dashboard'])]
    #[TestWith(['user.job-orders.index'])]
    #[TestWith(['user.messages.index'])]
    #[TestWith(['user.settings'])]
    public function test_user_pages_require_a_team_session(string $route): void
    {
        $this->get(route($route))->assertRedirect(route('user.login'));
        $this->actingAs(User::factory()->administrator()->create())->get(route($route))->assertForbidden();
    }

    public function test_user_sees_only_assigned_jobs_in_the_list_details_and_calendar(): void
    {
        $member = User::factory()->create();
        $assigned = JobOrder::factory()->hasAttached($member, [], 'assignees')->create([
            'title' => 'Assigned software project', 'description' => 'Private instructions for this assignment.',
            'created_at' => now()->subDay(), 'due_date' => now()->format('Y-m-d'),
        ]);
        $unassigned = JobOrder::factory()->create(['title' => 'Other users project', 'due_date' => now()->format('Y-m-d')]);
        $this->actingAs($member)->get(route('user.job-orders.index'))->assertOk()->assertSee($assigned->title)
            ->assertDontSee($unassigned->title)->assertDontSee('Create Job Order')
            ->assertSee(route('user.job-orders.show', $assigned), false)->assertDontSee(route('admin.job-orders.edit', $assigned), false);
        $this->get(route('user.job-orders.show', $assigned))->assertOk()->assertSee($assigned->description)
            ->assertDontSee('Save Changes')->assertDontSee('User Roles');
        $this->get(route('user.job-orders.show', $unassigned))->assertForbidden();
        $this->get(route('user.dashboard', ['month' => now('Asia/Manila')->format('Y-m'), 'day' => now('Asia/Manila')->toDateString()]))
            ->assertOk()->assertSee($assigned->title)->assertDontSee($unassigned->title)
            ->assertViewHas('calendarTotals', fn (array $totals): bool => $totals['due'] === 1);
        $assigned->assignees()->detach($member);
        $this->get(route('user.job-orders.show', $assigned))->assertForbidden();
        $this->get(route('user.job-orders.index'))->assertOk()->assertDontSee($assigned->title);
    }

    #[TestWith(['get', 'admin.users.index'])]
    #[TestWith(['post', 'admin.users.store'])]
    #[TestWith(['post', 'admin.job-orders.store'])]
    #[TestWith(['patch', 'admin.settings.maintenance'])]
    #[TestWith(['post', 'admin.messages.store'])]
    public function test_users_cannot_invoke_administrator_actions(string $method, string $route): void
    {
        $this->actingAs(User::factory()->create())->{$method}(route($route))->assertForbidden();
    }

    public function test_user_routes_do_not_offer_job_creation_or_user_management(): void
    {
        $this->actingAs(User::factory()->create())->get('/user/users')->assertNotFound();
        $this->post('/user/job-orders', [])->assertStatus(405);
        $this->post('/user/messages', [])->assertStatus(405);
        $this->patch('/user/settings/maintenance', [])->assertNotFound();
    }

    public function test_assigned_users_cannot_edit_jobs_accounts_or_group_members(): void
    {
        $member = User::factory()->create();
        $job = JobOrder::factory()->hasAttached($member, [], 'assignees')->create();
        $group = MessageGroup::factory()->hasAttached($member, [], 'members')->create();
        $this->actingAs($member)->patch(route('admin.job-orders.update', $job), ['title' => 'Changed by member'])->assertForbidden();
        $this->patch(route('admin.users.update', $member), ['is_admin' => true])->assertForbidden();
        $this->patch(route('admin.messages.update', $group), ['name' => 'Changed group', 'members' => []])->assertForbidden();
        $this->assertFalse($member->fresh()->is_admin);
        $this->assertNotSame('Changed by member', $job->fresh()->title);
        $this->assertNotSame('Changed group', $group->fresh()->name);
    }

    public function test_users_can_read_and_reply_to_their_groups_and_direct_messages(): void
    {
        $member = User::factory()->create();
        $group = MessageGroup::factory()->hasAttached($member, [], 'members')->create(['name' => 'Software chat']);
        $direct = MessageGroup::factory()->direct()->for($member, 'recipient')->create();
        $foreign = MessageGroup::factory()->create(['name' => 'Foreign private chat']);
        GroupMessage::factory()->for($group, 'group')->create(['body' => 'Admin announcement']);
        $this->actingAs($member)->get(route('user.messages.index'))->assertOk()->assertSee('Software chat')
            ->assertSee($direct->creator->name)->assertDontSee($foreign->name)->assertDontSee('New Group')
            ->assertDontSee(route('admin.messages.direct.create'), false);
        foreach ([$group, $direct] as $conversation) {
            $this->get(route('user.messages.show', $conversation))->assertOk()->assertDontSee('Manage Members')
                ->assertSee(route('user.messages.send', $conversation), false)->assertSee('admin-messages-', false);
            $details = ['body' => 'Team member reply', 'client_id' => (string) Str::uuid()];
            $this->postJson(route('user.messages.send', $conversation), $details)->assertOk();
            $this->postJson(route('user.messages.send', $conversation), $details)->assertOk();
            $this->assertSame(1, $conversation->messages()->where('user_id', $member->id)->count());
            $this->getJson(route('user.messages.feed', [$conversation, 'after' => 0]))->assertOk()->assertSee('Team member reply');
        }
        $this->get(route('admin.messages.show', $group))->assertForbidden();
    }

    #[TestWith(['get', 'user.messages.show'])]
    #[TestWith(['get', 'user.messages.feed'])]
    #[TestWith(['post', 'user.messages.send'])]
    public function test_users_cannot_access_other_conversations_or_groups_they_were_removed_from(string $method, string $route): void
    {
        $member = User::factory()->create();
        $group = MessageGroup::factory()->hasAttached($member, [], 'members')->create();
        $group->members()->detach($member);
        $this->actingAs($member)->{$method}(route($route, $group))->assertForbidden();
        $this->assertDatabaseCount('group_messages', 0);
        $this->get(route('user.messages.index'))->assertOk()->assertDontSee($group->name);
    }

    public function test_reply_validation_and_normal_submission_use_the_user_conversation_route(): void
    {
        $member = User::factory()->create();
        $group = MessageGroup::factory()->hasAttached($member, [], 'members')->create();
        $this->actingAs($member)->post(route('user.messages.send', $group), [
            'body' => ' ', 'client_id' => (string) Str::uuid(),
        ])->assertRedirect(route('user.messages.show', $group))->assertSessionHasErrorsIn('groupMessage', 'body');
        $this->post(route('user.messages.send', $group), ['body' => 'Hello admin', 'client_id' => (string) Str::uuid()])
            ->assertRedirect(route('user.messages.show', $group));
    }

    public function test_personal_settings_can_only_change_the_signed_in_users_account(): void
    {
        $member = User::factory()->create(['password' => 'OldMember123']);
        $other = User::factory()->create(['password' => 'OtherPassword123']);
        $this->actingAs($member)->get(route('user.settings'))->assertOk()->assertSee('Appearance')
            ->assertSee('Change Password')->assertDontSee('Website Maintenance')->assertDontSee('User Roles')
            ->assertSee('minlength="8"', false);
        $this->patch(route('user.settings.appearance'), ['theme' => 'dark', 'user_id' => $other->id])
            ->assertRedirect(route('user.settings').'#appearance');
        $this->assertSame('dark', $member->fresh()->admin_theme);
        $this->assertSame('light', $other->fresh()->admin_theme);
        $this->patch(route('user.settings.password'), [
            'current_password' => 'OldMember123', 'password' => 'New12345', 'password_confirmation' => 'New12345', 'user_id' => $other->id,
        ])->assertSessionHasNoErrors()->assertRedirect(route('user.settings').'#password');
        $this->assertTrue(Hash::check('New12345', $member->fresh()->password));
        $this->assertTrue(Hash::check('OtherPassword123', $other->fresh()->password));
    }

    public function test_incorrect_current_password_and_invalid_theme_are_rejected_in_user_settings(): void
    {
        $member = User::factory()->create(['password' => 'Original123']);
        $this->actingAs($member)->patch(route('user.settings.password'), [
            'current_password' => 'wrong', 'password' => 'Updated123', 'password_confirmation' => 'Updated123',
        ])->assertRedirect(route('user.settings').'#password')->assertSessionHasErrorsIn('passwordUpdate', 'current_password');
        $this->patch(route('user.settings.appearance'), ['theme' => 'invalid'])
            ->assertRedirect(route('user.settings').'#appearance')->assertSessionHasErrorsIn('appearanceUpdate', 'theme');
        $this->assertTrue(Hash::check('Original123', $member->fresh()->password));
    }

    public function test_user_logout_clears_the_session_and_returns_to_user_sign_in(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['private-marker' => 'value']);
        $this->post(route('user.logout'))->assertRedirect(route('user.login'))->assertSessionMissing('private-marker');
        $this->assertGuest();
        $this->get(route('user.dashboard'))->assertRedirect(route('user.login'));
    }

    public function test_public_maintenance_does_not_block_the_internal_user_workspace(): void
    {
        $this->app->instance(MaintenanceMode::class, new ArrayMaintenanceMode);
        $this->app->make(MaintenanceMode::class)->activate(['time' => now()->timestamp, 'status' => 503]);
        $this->get(route('home'))->assertServiceUnavailable();
        $this->get(route('user.login'))->assertOk();
        $this->actingAs(User::factory()->create())->get(route('user.dashboard'))->assertOk();
        $this->app->make(MaintenanceMode::class)->deactivate();
    }
}
