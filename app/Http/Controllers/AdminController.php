<?php

namespace App\Http\Controllers;

use App\Mail\SettingsTestMail;
use App\Models\Department;
use App\Models\DepartmentMembership;
use App\Models\EmailChannel;
use App\Models\HelpTopic;
use App\Models\Priority;
use App\Models\SlaPlan;
use App\Models\SystemSetting;
use App\Models\Ticket;
use App\Models\User;
use App\Support\ImapConnectionTester;
use App\Support\MailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function settings(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        return view('admin.settings', [
            'departments' => Department::orderBy('name')->get(),
            'helpTopics' => HelpTopic::with(['department', 'priority', 'slaPlan'])->orderBy('name')->get(),
            'priorities' => Priority::orderBy('level')->get(),
            'slaPlans' => SlaPlan::orderBy('name')->get(),
            'agents' => User::with('departments')->whereIn('role', ['admin', 'agent', 'manager'])->orderBy('name')->get(),
            'memberships' => DepartmentMembership::with(['user', 'department'])
                ->whereHas('user', fn ($query) => $query->whereIn('role', ['admin', 'agent', 'manager']))
                ->join('users', 'department_memberships.user_id', '=', 'users.id')
                ->join('departments', 'department_memberships.department_id', '=', 'departments.id')
                ->orderBy('users.name')
                ->orderBy('departments.name')
                ->select('department_memberships.*')
                ->get(),
            'emailChannels' => EmailChannel::with(['department', 'helpTopic'])->orderBy('name')->get(),
            'settings' => SystemSetting::orderBy('group')->orderBy('key')->get()->groupBy('group'),
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'portal_name' => ['required', 'string', 'max:120'],
            'support_email' => ['nullable', 'email'],
            'smtp_host' => ['nullable', 'string', 'max:190'],
            'smtp_port' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'smtp_scheme' => ['nullable', 'in:smtp,smtps'],
            'smtp_username' => ['nullable', 'string', 'max:190'],
            'smtp_password' => ['nullable', 'string', 'max:190'],
        ]);

        foreach ($data as $key => $value) {
            if ($key === 'smtp_password' && blank($value)) {
                continue;
            }

            SystemSetting::updateOrCreate(
                ['group' => str_starts_with($key, 'smtp_') || str_starts_with($key, 'incoming_') ? 'email' : 'general', 'key' => $key],
                ['value' => $value, 'is_secret' => $key === 'smtp_password']
            );
        }

        return back()->with('status', 'Settings saved.');
    }

    public function testEmailSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'test_email' => ['required', 'email', 'max:190'],
        ]);

        try {
            MailSettings::apply();

            Mail::to($data['test_email'])->send(new SettingsTestMail());
        } catch (\Throwable $exception) {
            Log::warning('Failed to send settings test email.', ['error' => $exception->getMessage()]);

            return back()->withErrors(['test_email' => 'Test email failed: '.$exception->getMessage()]);
        }

        return back()->with('status', 'Test email sent to '.$data['test_email'].'.');
    }

    public function storeDepartment(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        Department::create($request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]));

        return back()->with('status', 'Department added.');
    }

    public function updateDepartment(Request $request, Department $department): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $department->update($request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email'],
            'description' => ['nullable', 'string', 'max:1000'],
            'active' => ['required', 'boolean'],
        ]));

        return back()->with('status', 'Department updated.');
    }

    public function destroyDepartment(Request $request, Department $department): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        if (
            $department->tickets()->exists()
            || HelpTopic::where('department_id', $department->id)->exists()
            || User::where('department_id', $department->id)->exists()
            || DepartmentMembership::where('department_id', $department->id)->exists()
        ) {
            throw ValidationException::withMessages([
                'department' => 'This department is in use. Disable it or move its topics, tickets, and agents before deleting.',
            ]);
        }

        $department->delete();

        return back()->with('status', 'Department deleted.');
    }

    public function storeHelpTopic(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        HelpTopic::create($request->validate([
            'name' => ['required', 'string', 'max:160'],
            'department_id' => ['required', 'exists:departments,id'],
            'priority_id' => ['required', 'exists:priorities,id'],
            'sla_plan_id' => ['nullable', 'exists:sla_plans,id'],
            'active' => ['required', 'boolean'],
        ]));

        return back()->with('status', 'Help topic added.');
    }

    public function updateHelpTopic(Request $request, HelpTopic $helpTopic): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $helpTopic->update($request->validate([
            'name' => ['required', 'string', 'max:160'],
            'department_id' => ['required', 'exists:departments,id'],
            'priority_id' => ['required', 'exists:priorities,id'],
            'sla_plan_id' => ['nullable', 'exists:sla_plans,id'],
            'active' => ['required', 'boolean'],
        ]));

        return back()->with('status', 'Help topic updated.');
    }

    public function destroyHelpTopic(Request $request, HelpTopic $helpTopic): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        if ($helpTopic->tickets()->exists()) {
            throw ValidationException::withMessages([
                'help_topic' => 'This help topic is in use by existing tickets. Disable it instead of deleting.',
            ]);
        }

        $helpTopic->delete();

        return back()->with('status', 'Help topic deleted.');
    }

    public function storeEmailChannel(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        EmailChannel::create($this->validateEmailChannel($request, passwordRequired: true));

        return back()->with('status', 'Email channel added.');
    }

    public function updateEmailChannel(Request $request, EmailChannel $emailChannel): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $this->validateEmailChannel($request, passwordRequired: false);

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        }

        $emailChannel->update($data);

        return back()->with('status', 'Email channel updated.');
    }

    public function destroyEmailChannel(Request $request, EmailChannel $emailChannel): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $emailChannel->delete();

        return back()->with('status', 'Email channel deleted.');
    }

    public function testEmailChannel(Request $request, EmailChannel $emailChannel, ImapConnectionTester $tester): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        try {
            $message = $tester->test($emailChannel);
            $emailChannel->update([
                'last_tested_at' => now(),
                'last_test_status' => 'success',
                'last_test_message' => $message,
            ]);
        } catch (\Throwable $exception) {
            Log::warning('Failed to test inbound email channel.', [
                'email_channel_id' => $emailChannel->id,
                'error' => $exception->getMessage(),
            ]);

            $emailChannel->update([
                'last_tested_at' => now(),
                'last_test_status' => 'failed',
                'last_test_message' => $exception->getMessage(),
            ]);

            return back()->withErrors(['email_channel' => 'Connection test failed: '.$exception->getMessage()]);
        }

        return back()->with('status', 'Email channel connection test passed.');
    }

    public function pollEmailChannels(Request $request, ?EmailChannel $emailChannel = null): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $options = ['--limit' => 25];

        if ($emailChannel) {
            $options['--channel'] = $emailChannel->id;
        }

        Artisan::call('mail:poll-inbound', $options);

        $output = trim(Artisan::output());

        return back()->with('status', $output ?: 'Inbound email poll completed.');
    }

    public function storeAgent(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'unique:users,email'],
            'role' => ['required', 'in:admin,manager,agent'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'password' => ['required', 'string', 'min:6'],
        ]);

        $departmentId = blank($data['department_id'] ?? null) ? null : (int) $data['department_id'];
        $data['department_id'] = $departmentId;
        $user = User::create([...$data, 'password' => Hash::make($data['password'])]);

        if ($departmentId) {
            $this->syncDefaultMembership($user, (int) $departmentId, $data['role']);
        }

        return back()->with('status', 'Agent added.');
    }

    public function updateAgent(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'unique:users,email,'.$user->id],
            'role' => ['required', 'in:admin,manager,agent'],
            'department_id' => ['nullable', 'exists:departments,id'],
            'active' => ['required', 'boolean'],
            'password' => ['nullable', 'string', 'min:6'],
        ]);

        $departmentId = blank($data['department_id'] ?? null) ? null : (int) $data['department_id'];
        $data['department_id'] = $departmentId;

        if (blank($data['password'] ?? null)) {
            unset($data['password']);
        } else {
            $data['password'] = Hash::make($data['password']);
        }

        $user->update($data);

        if ($departmentId) {
            $this->syncDefaultMembership($user, (int) $departmentId, $data['role']);
        }

        return back()->with('status', 'Agent updated.');
    }

    public function storeMembership(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'department_id' => ['required', 'exists:departments,id'],
            'access_level' => ['required', 'in:member,manager'],
        ]);

        $user = User::findOrFail($data['user_id']);
        abort_unless(in_array($user->role, ['admin', 'manager', 'agent'], true), 403);

        DepartmentMembership::updateOrCreate(
            ['user_id' => $user->id, 'department_id' => $data['department_id']],
            ['access_level' => $data['access_level']]
        );

        $user->update(['department_id' => $data['department_id']]);

        return back()->with('status', 'Department access saved.');
    }

    public function updateMembership(Request $request, DepartmentMembership $membership): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'access_level' => ['required', 'in:member,manager'],
        ]);

        $membership->update($data);

        return back()->with('status', 'Department access updated.');
    }

    public function destroyMembership(Request $request, DepartmentMembership $membership): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $user = $membership->user;
        $departmentId = $membership->department_id;
        $membership->delete();

        if ((int) $user->department_id === (int) $departmentId) {
            $user->update(['department_id' => $user->memberships()->value('department_id')]);
        }

        return back()->with('status', 'Department access removed.');
    }

    public function destroyAgent(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        if ($request->user()->is($user)) {
            throw ValidationException::withMessages([
                'agent' => 'You cannot delete your own account while logged in.',
            ]);
        }

        abort_unless(in_array($user->role, ['admin', 'manager', 'agent'], true), 403);

        if (Ticket::where('requester_id', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'agent' => 'This account has requester ticket history. Disable it instead of deleting.',
            ]);
        }

        $user->delete();

        return back()->with('status', 'Agent deleted.');
    }

    private function validateEmailChannel(Request $request, bool $passwordRequired): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'host' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'encryption' => ['required', 'in:ssl,tls,none'],
            'username' => ['required', 'string', 'max:190'],
            'password' => [$passwordRequired ? 'required' : 'nullable', 'string', 'max:500'],
            'mailbox' => ['required', 'string', 'max:190', 'regex:/^[A-Za-z0-9 ._\/&+\-]+$/'],
            'processed_mailbox' => ['nullable', 'string', 'max:190', 'regex:/^[A-Za-z0-9 ._\/&+\-]+$/'],
            'department_id' => ['required', 'exists:departments,id'],
            'help_topic_id' => ['nullable', 'exists:help_topics,id'],
            'mark_seen' => ['required', 'boolean'],
            'active' => ['required', 'boolean'],
        ]);
    }

    private function syncDefaultMembership(User $user, int $departmentId, string $role): void
    {
        DepartmentMembership::updateOrCreate(
            ['user_id' => $user->id, 'department_id' => $departmentId],
            ['access_level' => $role === 'manager' ? 'manager' : 'member']
        );
    }
}
