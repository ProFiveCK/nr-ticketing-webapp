<?php

namespace Tests\Feature;

use App\Mail\TicketActivityNotification;
use App\Mail\TicketRequesterReplyNotification;
use App\Mail\SettingsTestMail;
use App\Models\Department;
use App\Models\DepartmentMembership;
use App\Models\EmailChannel;
use App\Models\HelpTopic;
use App\Models\Priority;
use App\Models\SlaPlan;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use App\Support\ImapConnectionTester;
use App\Support\InboundEmailImporter;
use Tests\TestCase;

class TicketingFlowTest extends TestCase
{
    public function test_public_user_can_submit_ticket(): void
    {
        Mail::fake();
        $topic = $this->helpTopic();

        $response = $this->withSession(['_token' => 'test-token'])->post(route('portal.ticket.store'), [
            '_token' => 'test-token',
            'name' => 'Public Requester',
            'email' => 'public-requester-'.uniqid().'@example.nr',
            'help_topic_id' => $topic->id,
            'subject' => 'Test public ticket',
            'body' => 'This is a public ticket submitted through the portal.',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('tickets', [
            'subject' => 'Test public ticket',
            'department_id' => $topic->department_id,
        ]);
        $this->assertDatabaseHas('ticket_messages', [
            'body' => 'This is a public ticket submitted through the portal.',
            'type' => 'reply',
        ]);
        Mail::assertSent(TicketActivityNotification::class, fn ($mail) => $mail->activity === 'created');
    }

    public function test_submitted_ticket_attachment_is_visible_and_downloadable(): void
    {
        Storage::fake('local');
        Mail::fake();

        $topic = $this->helpTopic();
        $file = UploadedFile::fake()->create('cashbook-query.pdf', 64, 'application/pdf');

        $this->withSession(['_token' => 'attachment-token'])->post(route('portal.ticket.store'), [
            '_token' => 'attachment-token',
            'name' => 'Attachment Requester',
            'email' => 'attachment-requester-'.uniqid().'@example.nr',
            'help_topic_id' => $topic->id,
            'subject' => 'Ticket with attachment',
            'body' => 'This ticket should keep the uploaded attachment.',
            'attachments' => [$file],
        ])->assertRedirect();

        $ticket = \App\Models\Ticket::where('subject', 'Ticket with attachment')->firstOrFail();
        $message = $ticket->messages()->firstOrFail();
        $attachment = $message->attachments[0] ?? null;

        $this->assertSame('cashbook-query.pdf', $attachment['name'] ?? null);
        Storage::assertExists($attachment['path']);

        $this->get(route('portal.ticket.show', $ticket->uuid))
            ->assertOk()
            ->assertSee('cashbook-query.pdf');

        $agent = User::where('email', 'feature-agent@example.nr')->firstOrFail();
        $this->actingAs($agent)
            ->get(route('agent.tickets.show', $ticket))
            ->assertOk()
            ->assertSee('cashbook-query.pdf');

        $this->get(route('tickets.attachments.show', [$ticket->uuid, $message, 0]))
            ->assertOk()
            ->assertDownload('cashbook-query.pdf');
    }

    public function test_admin_can_access_workspace_and_settings(): void
    {
        $department = Department::firstOrCreate(['name' => 'Test Admin Department']);
        $admin = User::firstOrCreate(['email' => 'feature-admin@example.nr'], [
            'name' => 'Feature Admin',
            'password' => Hash::make('FeatureAdmin!2026'),
            'role' => 'admin',
            'department_id' => $department->id,
        ]);

        $this->actingAs($admin)->get(route('agent.dashboard'))->assertOk()->assertSee('Dashboard');
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee('General and email');
    }

    public function test_admin_can_update_department_and_move_agent(): void
    {
        $sourceDepartment = Department::firstOrCreate(['name' => 'Source Department']);
        $targetDepartment = Department::firstOrCreate(['name' => 'Target Department']);
        $admin = User::firstOrCreate(['email' => 'movement-admin@example.nr'], [
            'name' => 'Movement Admin',
            'password' => Hash::make('MovementAdmin!2026'),
            'role' => 'admin',
            'department_id' => $sourceDepartment->id,
        ]);
        $agent = User::firstOrCreate(['email' => 'movement-agent@example.nr'], [
            'name' => 'Movement Agent',
            'password' => Hash::make('MovementAgent!2026'),
            'role' => 'agent',
            'department_id' => $sourceDepartment->id,
        ]);

        $this->withSession(['_token' => 'admin-token'])->actingAs($admin)->patch(route('admin.departments.update', $targetDepartment), [
            '_token' => 'admin-token',
            'name' => 'Target Department Updated',
            'email' => 'target@example.nr',
            'description' => 'Updated description',
            'active' => '1',
        ])->assertRedirect();

        $this->withSession(['_token' => 'agent-token'])->actingAs($admin)->patch(route('admin.agents.update', $agent), [
            '_token' => 'agent-token',
            'name' => 'Movement Agent Updated',
            'email' => 'movement-agent@example.nr',
            'role' => 'manager',
            'department_id' => $targetDepartment->id,
            'active' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('departments', [
            'id' => $targetDepartment->id,
            'name' => 'Target Department Updated',
            'email' => 'target@example.nr',
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $agent->id,
            'name' => 'Movement Agent Updated',
            'role' => 'manager',
            'department_id' => $targetDepartment->id,
        ]);
        $this->assertDatabaseHas('department_memberships', [
            'user_id' => $agent->id,
            'department_id' => $targetDepartment->id,
            'access_level' => 'manager',
        ]);
    }

    public function test_admin_can_manage_agent_department_access(): void
    {
        $adminDepartment = Department::firstOrCreate(['name' => 'Access Admin Department']);
        $department = Department::firstOrCreate(['name' => 'Access Managed Department']);
        $admin = User::firstOrCreate(['email' => 'access-admin@example.nr'], [
            'name' => 'Access Admin',
            'password' => Hash::make('AccessAdmin!2026'),
            'role' => 'admin',
            'department_id' => $adminDepartment->id,
        ]);
        $agent = User::firstOrCreate(['email' => 'access-agent@example.nr'], [
            'name' => 'Access Agent',
            'password' => Hash::make('AccessAgent!2026'),
            'role' => 'agent',
            'department_id' => null,
        ]);

        $this->withSession(['_token' => 'access-token'])
            ->actingAs($admin)
            ->post(route('admin.department-access.store'), [
                '_token' => 'access-token',
                'user_id' => $agent->id,
                'department_id' => $department->id,
                'access_level' => 'member',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Department access saved.');

        $membership = DepartmentMembership::where('user_id', $agent->id)->where('department_id', $department->id)->firstOrFail();

        $this->withSession(['_token' => 'access-update-token'])
            ->actingAs($admin)
            ->patch(route('admin.department-access.update', $membership), [
                '_token' => 'access-update-token',
                'access_level' => 'manager',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Department access updated.');

        $this->assertDatabaseHas('department_memberships', [
            'id' => $membership->id,
            'access_level' => 'manager',
        ]);

        $this->withSession(['_token' => 'access-delete-token'])
            ->actingAs($admin)
            ->delete(route('admin.department-access.destroy', $membership), ['_token' => 'access-delete-token'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Department access removed.');

        $this->assertDatabaseMissing('department_memberships', ['id' => $membership->id]);
    }

    public function test_agent_assignment_sends_department_notification(): void
    {
        Mail::fake();

        $department = Department::firstOrCreate(['name' => 'Assignment Department']);
        $priority = Priority::firstOrCreate(['name' => 'Assignment Normal'], ['level' => 2, 'color' => '#2563eb']);
        $topic = HelpTopic::firstOrCreate(['name' => 'Assignment Support'], [
            'department_id' => $department->id,
            'priority_id' => $priority->id,
            'sla_plan_id' => null,
        ]);
        $admin = User::firstOrCreate(['email' => 'assignment-admin@example.nr'], [
            'name' => 'Assignment Admin',
            'password' => Hash::make('Admin6'),
            'role' => 'admin',
            'department_id' => $department->id,
        ]);
        $agent = User::firstOrCreate(['email' => 'assignment-agent@example.nr'], [
            'name' => 'Assignment Agent',
            'password' => Hash::make('Agent6'),
            'role' => 'agent',
            'department_id' => null,
        ]);
        DepartmentMembership::updateOrCreate(
            ['user_id' => $agent->id, 'department_id' => $department->id],
            ['access_level' => 'member']
        );
        $requester = User::firstOrCreate(['email' => 'assignment-requester@example.nr'], [
            'name' => 'Assignment Requester',
            'password' => Hash::make('Requester6'),
            'role' => 'requester',
        ]);
        $ticket = \App\Models\Ticket::create([
            'subject' => 'Assign this ticket',
            'requester_id' => $requester->id,
            'department_id' => $department->id,
            'help_topic_id' => $topic->id,
            'priority_id' => $priority->id,
        ]);

        $this->withSession(['_token' => 'assignment-token'])
            ->actingAs($admin)
            ->patch(route('agent.tickets.update', $ticket), [
                '_token' => 'assignment-token',
                'status' => 'open',
                'assigned_user_id' => $agent->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Ticket updated.');

        Mail::assertSent(TicketActivityNotification::class, fn ($mail) => $mail->activity === 'assigned');
    }

    public function test_ticket_cannot_be_assigned_and_closed_in_the_same_update(): void
    {
        Mail::fake();

        $department = Department::firstOrCreate(['name' => 'Guarded Assignment Department']);
        $priority = Priority::firstOrCreate(['name' => 'Guarded Assignment Normal'], ['level' => 2, 'color' => '#2563eb']);
        $topic = HelpTopic::firstOrCreate(['name' => 'Guarded Assignment Support'], [
            'department_id' => $department->id,
            'priority_id' => $priority->id,
            'sla_plan_id' => null,
        ]);
        $admin = User::firstOrCreate(['email' => 'guarded-assignment-admin@example.nr'], [
            'name' => 'Guarded Assignment Admin',
            'password' => Hash::make('Admin6'),
            'role' => 'admin',
            'department_id' => $department->id,
        ]);
        $agent = User::firstOrCreate(['email' => 'guarded-assignment-agent@example.nr'], [
            'name' => 'Guarded Assignment Agent',
            'password' => Hash::make('Agent6'),
            'role' => 'agent',
            'department_id' => $department->id,
        ]);
        $requester = User::firstOrCreate(['email' => 'guarded-assignment-requester@example.nr'], [
            'name' => 'Guarded Assignment Requester',
            'password' => Hash::make('Requester6'),
            'role' => 'requester',
        ]);
        $ticket = \App\Models\Ticket::create([
            'subject' => 'Do not assign and close',
            'requester_id' => $requester->id,
            'department_id' => $department->id,
            'help_topic_id' => $topic->id,
            'priority_id' => $priority->id,
        ]);

        $this->withSession(['_token' => 'guarded-assignment-token'])
            ->actingAs($admin)
            ->from(route('agent.tickets.show', $ticket))
            ->patch(route('agent.tickets.update', $ticket), [
                '_token' => 'guarded-assignment-token',
                'status' => 'closed',
                'assigned_user_id' => $agent->id,
            ])
            ->assertRedirect(route('agent.tickets.show', $ticket))
            ->assertSessionHasErrors('status');

        $ticket->refresh();

        $this->assertSame('open', $ticket->status);
        $this->assertNull($ticket->assigned_user_id);
        $this->assertNull($ticket->closed_at);
        Mail::assertNothingSent();
    }

    public function test_agent_can_see_tickets_for_multiple_department_memberships(): void
    {
        $firstDepartment = Department::firstOrCreate(['name' => 'Visibility First Department']);
        $secondDepartment = Department::firstOrCreate(['name' => 'Visibility Second Department']);
        $thirdDepartment = Department::firstOrCreate(['name' => 'Visibility Third Department']);
        $priority = Priority::firstOrCreate(['name' => 'Visibility Normal'], ['level' => 2, 'color' => '#2563eb']);
        $requester = User::firstOrCreate(['email' => 'visibility-requester@example.nr'], [
            'name' => 'Visibility Requester',
            'password' => Hash::make('Requester6'),
            'role' => 'requester',
        ]);
        $agent = User::firstOrCreate(['email' => 'visibility-agent@example.nr'], [
            'name' => 'Visibility Agent',
            'password' => Hash::make('Agent6'),
            'role' => 'agent',
            'department_id' => null,
        ]);

        foreach ([$firstDepartment, $secondDepartment] as $department) {
            DepartmentMembership::updateOrCreate(
                ['user_id' => $agent->id, 'department_id' => $department->id],
                ['access_level' => 'member']
            );
        }

        $firstTopic = HelpTopic::firstOrCreate(['name' => 'Visibility First Support'], [
            'department_id' => $firstDepartment->id,
            'priority_id' => $priority->id,
            'sla_plan_id' => null,
        ]);
        $secondTopic = HelpTopic::firstOrCreate(['name' => 'Visibility Second Support'], [
            'department_id' => $secondDepartment->id,
            'priority_id' => $priority->id,
            'sla_plan_id' => null,
        ]);
        $thirdTopic = HelpTopic::firstOrCreate(['name' => 'Visibility Third Support'], [
            'department_id' => $thirdDepartment->id,
            'priority_id' => $priority->id,
            'sla_plan_id' => null,
        ]);

        \App\Models\Ticket::create([
            'subject' => 'Visible first department ticket',
            'requester_id' => $requester->id,
            'department_id' => $firstDepartment->id,
            'help_topic_id' => $firstTopic->id,
            'priority_id' => $priority->id,
        ]);
        \App\Models\Ticket::create([
            'subject' => 'Visible second department ticket',
            'requester_id' => $requester->id,
            'department_id' => $secondDepartment->id,
            'help_topic_id' => $secondTopic->id,
            'priority_id' => $priority->id,
        ]);
        \App\Models\Ticket::create([
            'subject' => 'Hidden third department ticket',
            'requester_id' => $requester->id,
            'department_id' => $thirdDepartment->id,
            'help_topic_id' => $thirdTopic->id,
            'priority_id' => $priority->id,
        ]);

        $this->actingAs($agent)
            ->get(route('agent.tickets.index', ['status' => 'all']))
            ->assertOk()
            ->assertSee('Visible first department ticket')
            ->assertSee('Visible second department ticket')
            ->assertDontSee('Hidden third department ticket');
    }

    public function test_agent_reply_emails_requester_but_internal_note_does_not(): void
    {
        Mail::fake();

        $department = Department::firstOrCreate(['name' => 'Requester Reply Department']);
        $priority = Priority::firstOrCreate(['name' => 'Requester Reply Normal'], ['level' => 2, 'color' => '#2563eb']);
        $topic = HelpTopic::firstOrCreate(['name' => 'Requester Reply Support'], [
            'department_id' => $department->id,
            'priority_id' => $priority->id,
            'sla_plan_id' => null,
        ]);
        $agent = User::firstOrCreate(['email' => 'requester-reply-agent@example.nr'], [
            'name' => 'Requester Reply Agent',
            'password' => Hash::make('Agent6'),
            'role' => 'agent',
            'department_id' => null,
        ]);
        DepartmentMembership::updateOrCreate(
            ['user_id' => $agent->id, 'department_id' => $department->id],
            ['access_level' => 'member']
        );
        $requester = User::firstOrCreate(['email' => 'requester-reply-user@example.nr'], [
            'name' => 'Requester Reply User',
            'password' => Hash::make('Requester6'),
            'role' => 'requester',
        ]);
        $ticket = \App\Models\Ticket::create([
            'subject' => 'Need a requester reply',
            'requester_id' => $requester->id,
            'department_id' => $department->id,
            'help_topic_id' => $topic->id,
            'priority_id' => $priority->id,
        ]);

        $this->withSession(['_token' => 'requester-reply-token'])
            ->actingAs($agent)
            ->post(route('agent.tickets.message', $ticket), [
                '_token' => 'requester-reply-token',
                'type' => 'reply',
                'status' => 'answered',
                'body' => 'This response should be emailed to the requester.',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Reply added.');

        $ticket->refresh();

        $this->assertSame('answered', $ticket->status);
        $this->assertNull($ticket->closed_at);
        Mail::assertSent(TicketRequesterReplyNotification::class, function ($mail) use ($ticket): bool {
            $rendered = $mail->render();

            return $mail->ticket->is($ticket)
                && $mail->ticketStatus === 'answered'
                && $mail->activity === 'reply'
                && Str::contains($rendered, 'This response should be emailed to the requester.');
        });

        $this->withSession(['_token' => 'requester-note-token'])
            ->actingAs($agent)
            ->post(route('agent.tickets.message', $ticket), [
                '_token' => 'requester-note-token',
                'type' => 'note',
                'status' => 'closed',
                'body' => 'This is private and must not email the requester.',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Note added.');

        Mail::assertSent(TicketRequesterReplyNotification::class, 1);
        $this->assertSame('answered', $ticket->fresh()->status);

        $this->withSession(['_token' => 'requester-close-token'])
            ->actingAs($agent)
            ->post(route('agent.tickets.message', $ticket), [
                '_token' => 'requester-close-token',
                'type' => 'reply',
                'status' => 'closed',
                'body' => 'This response should close the ticket.',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Reply added.');

        $ticket->refresh();

        $this->assertSame('closed', $ticket->status);
        $this->assertNotNull($ticket->closed_at);
        Mail::assertSent(TicketRequesterReplyNotification::class, function ($mail) use ($ticket): bool {
            $rendered = $mail->render();

            return $mail->ticket->is($ticket)
                && $mail->ticketStatus === 'closed'
                && $mail->activity === 'closed'
                && Str::contains($mail->envelope()->subject, 'Ticket closed')
                && Str::contains($rendered, 'has responded to and closed your support ticket.');
        });

        $this->withSession(['_token' => 'requester-reopen-token'])
            ->actingAs($agent)
            ->post(route('agent.tickets.message', $ticket), [
                '_token' => 'requester-reopen-token',
                'type' => 'reply',
                'status' => 'answered',
                'body' => 'This response should reopen the ticket.',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Reply added.');

        $ticket->refresh();

        $this->assertSame('answered', $ticket->status);
        $this->assertNull($ticket->closed_at);
        Mail::assertSent(TicketRequesterReplyNotification::class, function ($mail) use ($ticket): bool {
            $rendered = $mail->render();

            return $mail->ticket->is($ticket)
                && $mail->ticketStatus === 'answered'
                && $mail->activity === 'reopened'
                && Str::contains($mail->envelope()->subject, 'Ticket reopened')
                && Str::contains($rendered, 'has responded to and reopened your support ticket.');
        });
    }

    public function test_admin_can_send_settings_test_email(): void
    {
        Mail::fake();

        $department = Department::firstOrCreate(['name' => 'Email Test Department']);
        $admin = User::firstOrCreate(['email' => 'email-test-admin@example.nr'], [
            'name' => 'Email Test Admin',
            'password' => Hash::make('EmailTestAdmin!2026'),
            'role' => 'admin',
            'department_id' => $department->id,
        ]);

        $this->withSession(['_token' => 'email-test-token'])
            ->actingAs($admin)
            ->post(route('admin.settings.test-email'), [
                '_token' => 'email-test-token',
                'test_email' => 'recipient@example.nr',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Test email sent to recipient@example.nr.');

        Mail::assertSent(SettingsTestMail::class);
    }

    public function test_admin_can_delete_unused_department_and_agent(): void
    {
        $adminDepartment = Department::firstOrCreate(['name' => 'Delete Admin Department']);
        $admin = User::firstOrCreate(['email' => 'delete-admin@example.nr'], [
            'name' => 'Delete Admin',
            'password' => Hash::make('DeleteAdmin!2026'),
            'role' => 'admin',
            'department_id' => $adminDepartment->id,
        ]);
        $department = Department::create(['name' => 'Temporary Department']);
        $agent = User::create([
            'name' => 'Temporary Agent',
            'email' => 'temporary-agent-'.uniqid().'@example.nr',
            'password' => Hash::make('TemporaryAgent!2026'),
            'role' => 'agent',
            'department_id' => null,
        ]);

        $this->withSession(['_token' => 'delete-department-token'])
            ->actingAs($admin)
            ->delete(route('admin.departments.destroy', $department), ['_token' => 'delete-department-token'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Department deleted.');

        $this->withSession(['_token' => 'delete-agent-token'])
            ->actingAs($admin)
            ->delete(route('admin.agents.destroy', $agent), ['_token' => 'delete-agent-token'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Agent deleted.');

        $this->assertDatabaseMissing('departments', ['id' => $department->id]);
        $this->assertDatabaseMissing('users', ['id' => $agent->id]);
    }

    public function test_admin_can_create_agent_with_six_character_password(): void
    {
        $department = Department::firstOrCreate(['name' => 'Short Password Department']);
        $admin = User::firstOrCreate(['email' => 'short-password-admin@example.nr'], [
            'name' => 'Short Password Admin',
            'password' => Hash::make('Admin6'),
            'role' => 'admin',
            'department_id' => $department->id,
        ]);

        $this->withSession(['_token' => 'short-password-token'])
            ->actingAs($admin)
            ->post(route('admin.agents.store'), [
                '_token' => 'short-password-token',
                'name' => 'Six Password Agent',
                'email' => 'six-password-agent@example.nr',
                'role' => 'agent',
                'department_id' => $department->id,
                'password' => 'Agent6',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Agent added.');

        $this->assertDatabaseHas('users', [
            'email' => 'six-password-agent@example.nr',
            'role' => 'agent',
            'department_id' => $department->id,
        ]);
    }

    public function test_admin_can_manage_help_topics(): void
    {
        $department = Department::firstOrCreate(['name' => 'Topic Admin Department']);
        $admin = User::firstOrCreate(['email' => 'topic-admin@example.nr'], [
            'name' => 'Topic Admin',
            'password' => Hash::make('TopicAdmin!2026'),
            'role' => 'admin',
            'department_id' => $department->id,
        ]);
        $priority = Priority::firstOrCreate(['name' => 'Topic Normal'], ['level' => 2, 'color' => '#2563eb']);
        $sla = SlaPlan::firstOrCreate(['name' => 'Topic Standard'], ['response_hours' => 8, 'resolution_hours' => 48]);

        $this->withSession(['_token' => 'store-topic-token'])
            ->actingAs($admin)
            ->post(route('admin.help-topics.store'), [
                '_token' => 'store-topic-token',
                'name' => 'Accounts Payable Query',
                'department_id' => $department->id,
                'priority_id' => $priority->id,
                'sla_plan_id' => $sla->id,
                'active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Help topic added.');

        $topic = HelpTopic::where('name', 'Accounts Payable Query')->firstOrFail();

        $this->withSession(['_token' => 'update-topic-token'])
            ->actingAs($admin)
            ->patch(route('admin.help-topics.update', $topic), [
                '_token' => 'update-topic-token',
                'name' => 'Accounts Payable Support',
                'department_id' => $department->id,
                'priority_id' => $priority->id,
                'sla_plan_id' => '',
                'active' => '0',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Help topic updated.');

        $this->assertDatabaseHas('help_topics', [
            'id' => $topic->id,
            'name' => 'Accounts Payable Support',
            'active' => false,
            'sla_plan_id' => null,
        ]);

        $this->withSession(['_token' => 'delete-topic-token'])
            ->actingAs($admin)
            ->delete(route('admin.help-topics.destroy', $topic), ['_token' => 'delete-topic-token'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Help topic deleted.');

        $this->assertDatabaseMissing('help_topics', ['id' => $topic->id]);
    }

    public function test_admin_can_manage_email_channels(): void
    {
        $department = Department::firstOrCreate(['name' => 'Channel Department']);
        $admin = User::firstOrCreate(['email' => 'channel-admin@example.nr'], [
            'name' => 'Channel Admin',
            'password' => Hash::make('ChannelAdmin!2026'),
            'role' => 'admin',
            'department_id' => $department->id,
        ]);
        $topic = $this->helpTopic();

        $this->withSession(['_token' => 'store-channel-token'])
            ->actingAs($admin)
            ->post(route('admin.email-channels.store'), [
                '_token' => 'store-channel-token',
                'name' => 'FMIS Inbox',
                'host' => 'imappro.zoho.com',
                'port' => 993,
                'encryption' => 'ssl',
                'username' => 'support@naurufinance.info',
                'password' => 'InboundPassword!2026',
                'mailbox' => 'INBOX/FMIS',
                'processed_mailbox' => 'INBOX/Processed',
                'department_id' => $department->id,
                'help_topic_id' => $topic->id,
                'mark_seen' => '1',
                'active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Email channel added.');

        $channel = EmailChannel::where('name', 'FMIS Inbox')->firstOrFail();
        $this->assertSame('InboundPassword!2026', $channel->password);
        $this->assertDatabaseHas('email_channels', ['id' => $channel->id, 'mailbox' => 'INBOX/FMIS']);

        $this->withSession(['_token' => 'update-channel-token'])
            ->actingAs($admin)
            ->patch(route('admin.email-channels.update', $channel), [
                '_token' => 'update-channel-token',
                'name' => 'FMIS Folder',
                'host' => 'imappro.zoho.com',
                'port' => 993,
                'encryption' => 'ssl',
                'username' => 'support@naurufinance.info',
                'password' => '',
                'mailbox' => 'INBOX/FMIS',
                'processed_mailbox' => '',
                'department_id' => $department->id,
                'help_topic_id' => '',
                'mark_seen' => '0',
                'active' => '1',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'Email channel updated.');

        $channel->refresh();
        $this->assertSame('FMIS Folder', $channel->name);
        $this->assertSame('InboundPassword!2026', $channel->password);
        $this->assertFalse($channel->mark_seen);

        $this->withSession(['_token' => 'delete-channel-token'])
            ->actingAs($admin)
            ->delete(route('admin.email-channels.destroy', $channel), ['_token' => 'delete-channel-token'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Email channel deleted.');

        $this->assertDatabaseMissing('email_channels', ['id' => $channel->id]);
    }

    public function test_admin_can_test_email_channel_connection(): void
    {
        $department = Department::firstOrCreate(['name' => 'Channel Test Department']);
        $admin = User::firstOrCreate(['email' => 'channel-test-admin@example.nr'], [
            'name' => 'Channel Test Admin',
            'password' => Hash::make('ChannelTestAdmin!2026'),
            'role' => 'admin',
            'department_id' => $department->id,
        ]);
        $channel = EmailChannel::create([
            'name' => 'Connection Test',
            'host' => 'imappro.zoho.com',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => 'support@naurufinance.info',
            'password' => 'InboundPassword!2026',
            'mailbox' => 'INBOX/FMIS',
            'department_id' => $department->id,
        ]);
        $tester = \Mockery::mock(ImapConnectionTester::class);
        $tester->shouldReceive('test')->once()->andReturn('Connected and selected INBOX/FMIS.');
        $this->app->instance(ImapConnectionTester::class, $tester);

        $this->withSession(['_token' => 'test-channel-token'])
            ->actingAs($admin)
            ->post(route('admin.email-channels.test', $channel), ['_token' => 'test-channel-token'])
            ->assertRedirect()
            ->assertSessionHas('status', 'Email channel connection test passed.');

        $channel->refresh();
        $this->assertSame('success', $channel->last_test_status);
        $this->assertSame('Connected and selected INBOX/FMIS.', $channel->last_test_message);
    }

    public function test_inbound_email_import_creates_ticket_and_deduplicates_uid(): void
    {
        Mail::fake();

        $department = Department::firstOrCreate(['name' => 'Inbound Department']);
        $priority = Priority::firstOrCreate(['name' => 'Inbound Normal'], ['level' => 2, 'color' => '#2563eb']);
        $topic = HelpTopic::firstOrCreate(['name' => 'Inbound Support'], [
            'department_id' => $department->id,
            'priority_id' => $priority->id,
            'sla_plan_id' => null,
        ]);
        User::firstOrCreate(['email' => 'inbound-agent@example.nr'], [
            'name' => 'Inbound Agent',
            'password' => Hash::make('InboundAgent!2026'),
            'role' => 'agent',
            'department_id' => $department->id,
        ]);
        $channel = EmailChannel::create([
            'name' => 'Inbound Channel',
            'host' => 'imappro.zoho.com',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => 'support@naurufinance.info',
            'password' => 'InboundPassword!2026',
            'mailbox' => 'INBOX/FMIS',
            'department_id' => $department->id,
            'help_topic_id' => $topic->id,
        ]);

        $raw = "From: Requester One <requester-one@example.nr>\r\nSubject: FMIS login issue\r\nMessage-ID: <abc@example.nr>\r\nContent-Type: text/plain\r\n\r\nPlease help with my FMIS login.";

        $ticket = app(InboundEmailImporter::class)->importRaw($channel, '101', $raw);
        $duplicate = app(InboundEmailImporter::class)->importRaw($channel, '101', $raw);

        $this->assertNotNull($ticket);
        $this->assertNull($duplicate);
        $this->assertDatabaseHas('tickets', [
            'subject' => 'FMIS login issue',
            'department_id' => $department->id,
            'help_topic_id' => $topic->id,
        ]);
        $this->assertDatabaseCount('imported_email_messages', 1);
        Mail::assertSent(TicketActivityNotification::class, fn ($mail) => $mail->activity === 'created');
    }

    public function test_inbound_email_reply_appends_to_existing_ticket(): void
    {
        Mail::fake();

        $department = Department::firstOrCreate(['name' => 'Reply Department']);
        $priority = Priority::firstOrCreate(['name' => 'Reply Normal'], ['level' => 2, 'color' => '#2563eb']);
        $topic = HelpTopic::firstOrCreate(['name' => 'Reply Support'], [
            'department_id' => $department->id,
            'priority_id' => $priority->id,
            'sla_plan_id' => null,
        ]);
        $requester = User::firstOrCreate(['email' => 'reply-requester@example.nr'], [
            'name' => 'Reply Requester',
            'password' => Hash::make('ReplyRequester!2026'),
            'role' => 'requester',
        ]);
        User::firstOrCreate(['email' => 'reply-agent@example.nr'], [
            'name' => 'Reply Agent',
            'password' => Hash::make('ReplyAgent!2026'),
            'role' => 'agent',
            'department_id' => $department->id,
        ]);
        $ticket = \App\Models\Ticket::create([
            'subject' => 'Existing request',
            'requester_id' => $requester->id,
            'department_id' => $department->id,
            'help_topic_id' => $topic->id,
            'priority_id' => $priority->id,
        ]);
        $channel = EmailChannel::create([
            'name' => 'Reply Channel',
            'host' => 'imappro.zoho.com',
            'port' => 993,
            'encryption' => 'ssl',
            'username' => 'support@naurufinance.info',
            'password' => 'InboundPassword!2026',
            'mailbox' => 'INBOX/FMIS',
            'department_id' => $department->id,
            'help_topic_id' => $topic->id,
        ]);

        $raw = "From: Reply Requester <reply-requester@example.nr>\r\nSubject: Re: {$ticket->number}\r\nMessage-ID: <reply@example.nr>\r\nContent-Type: text/plain\r\n\r\nHere is more information.";

        app(InboundEmailImporter::class)->importRaw($channel, '201', $raw);

        $this->assertDatabaseHas('ticket_messages', [
            'ticket_id' => $ticket->id,
            'body' => 'Here is more information.',
        ]);
        $this->assertDatabaseHas('imported_email_messages', [
            'ticket_id' => $ticket->id,
            'provider_uid' => '201',
            'action' => 'replied',
        ]);
        Mail::assertSent(TicketActivityNotification::class, fn ($mail) => $mail->activity === 'reply');
    }

    private function helpTopic(): HelpTopic
    {
        $department = Department::firstOrCreate(['name' => 'Feature Test Department']);
        $priority = Priority::firstOrCreate(['name' => 'Feature Normal'], ['level' => 2, 'color' => '#2563eb']);
        $sla = SlaPlan::firstOrCreate(['name' => 'Feature Standard'], ['response_hours' => 8, 'resolution_hours' => 72]);
        User::firstOrCreate(['email' => 'feature-agent@example.nr'], [
            'name' => 'Feature Agent',
            'password' => Hash::make('FeatureAgent!2026'),
            'role' => 'agent',
            'department_id' => $department->id,
        ]);

        return HelpTopic::firstOrCreate(['name' => 'Feature Support'], [
            'department_id' => $department->id,
            'priority_id' => $priority->id,
            'sla_plan_id' => $sla->id,
        ]);
    }
}
