<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\DepartmentMembership;
use App\Models\HelpTopic;
use App\Models\Priority;
use App\Models\SlaPlan;
use App\Models\SystemSetting;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $operations = Department::firstOrCreate(
            ['name' => 'Corporate Services'],
            ['email' => 'support@finance.gov.nr', 'description' => 'General internal support and routing.']
        );
        $budget = Department::firstOrCreate(
            ['name' => 'Budget and Planning'],
            ['email' => 'budget@finance.gov.nr', 'description' => 'Budget preparation and planning support.']
        );
        $payroll = Department::firstOrCreate(
            ['name' => 'Payroll'],
            ['email' => 'payroll@finance.gov.nr', 'description' => 'Payroll and staff payment requests.']
        );

        $normal = Priority::firstOrCreate(['name' => 'Normal'], ['level' => 2, 'color' => '#2563eb']);
        $high = Priority::firstOrCreate(['name' => 'High'], ['level' => 3, 'color' => '#b42318']);
        $standard = SlaPlan::firstOrCreate(['name' => 'Standard'], ['response_hours' => 8, 'resolution_hours' => 72]);
        $urgent = SlaPlan::firstOrCreate(['name' => 'Urgent'], ['response_hours' => 2, 'resolution_hours' => 24]);

        HelpTopic::firstOrCreate(['name' => 'General Finance Support'], [
            'department_id' => $operations->id,
            'priority_id' => $normal->id,
            'sla_plan_id' => $standard->id,
        ]);
        HelpTopic::firstOrCreate(['name' => 'Budget Query'], [
            'department_id' => $budget->id,
            'priority_id' => $normal->id,
            'sla_plan_id' => $standard->id,
        ]);
        HelpTopic::firstOrCreate(['name' => 'Payroll Issue'], [
            'department_id' => $payroll->id,
            'priority_id' => $high->id,
            'sla_plan_id' => $urgent->id,
        ]);

        $admin = User::firstOrCreate(['email' => 'admin@finance.gov.nr'], [
            'name' => 'Finance Helpdesk Admin',
            'password' => Hash::make('FinanceHelpdesk!2026'),
            'role' => 'admin',
            'department_id' => $operations->id,
        ]);
        $agent = User::firstOrCreate(['email' => 'agent@finance.gov.nr'], [
            'name' => 'Finance Support Agent',
            'password' => Hash::make('FinanceAgent!2026'),
            'role' => 'agent',
            'department_id' => $operations->id,
        ]);
        $requester = User::firstOrCreate(['email' => 'requester@example.nr'], [
            'name' => 'Sample Requester',
            'password' => Hash::make('Requester!2026'),
            'role' => 'requester',
        ]);

        $topic = HelpTopic::where('name', 'General Finance Support')->firstOrFail();
        $ticket = Ticket::firstOrCreate(['subject' => 'Sample request for Finance support'], [
            'requester_id' => $requester->id,
            'department_id' => $topic->department_id,
            'help_topic_id' => $topic->id,
            'priority_id' => $topic->priority_id,
            'sla_plan_id' => $topic->sla_plan_id,
            'assigned_user_id' => $admin->id,
            'due_at' => now()->addHours(72),
        ]);
        TicketMessage::firstOrCreate(['ticket_id' => $ticket->id, 'body' => 'This is a sample ticket created during setup.'], [
            'user_id' => $requester->id,
            'type' => 'reply',
        ]);

        DepartmentMembership::updateOrCreate(
            ['user_id' => $admin->id, 'department_id' => $operations->id],
            ['access_level' => 'manager']
        );
        DepartmentMembership::updateOrCreate(
            ['user_id' => $agent->id, 'department_id' => $operations->id],
            ['access_level' => 'member']
        );

        foreach ([
            ['general', 'portal_name', 'Department of Finance Helpdesk', false],
            ['general', 'support_email', 'support@finance.gov.nr', false],
            ['email', 'smtp_host', 'mailpit', false],
            ['email', 'smtp_port', '1025', false],
        ] as [$group, $key, $value, $secret]) {
            SystemSetting::firstOrCreate(['group' => $group, 'key' => $key], ['value' => $value, 'is_secret' => $secret]);
        }
    }
}
