@extends('layouts.app')

@section('content')
@php
    $setting = fn (string $group, string $key, ?string $fallback = null) => old($key, optional($settings->get($group, collect())->firstWhere('key', $key))->value ?? $fallback);
@endphp

<section class="section-heading compact-heading">
    <p class="eyebrow">Administration</p>
    <h1>Settings</h1>
    <p class="section-subtitle">Configure operational settings, department routing, and staff access from one workspace.</p>
</section>

<div class="settings-page">
    <aside class="settings-nav">
        <a href="#system">System</a>
        <a href="#email-channels">Email Channels</a>
        <a href="#organisation">Departments</a>
        <a href="#people">Agents</a>
        <a href="#reference">Reference</a>
    </aside>

    <div class="settings-content">
        <section id="system" class="settings-section">
            <div class="settings-section-header">
                <div>
                    <p class="eyebrow">System</p>
                    <h2>General and email</h2>
                </div>
            </div>

            <div class="settings-split">
                <form method="post" action="{{ route('admin.settings.save') }}" class="panel compact-form">
                    @csrf
                    <div class="field-group">
                        <h3>Portal identity</h3>
                        <div class="form-grid two">
                            <label>Portal name <input name="portal_name" value="{{ $setting('general', 'portal_name', 'Department of Finance Helpdesk') }}" required></label>
                            <label>Support email <input type="email" name="support_email" value="{{ $setting('general', 'support_email', 'support@finance.gov.nr') }}"></label>
                        </div>
                    </div>

                    <div class="field-group">
                        <h3>Outbound SMTP</h3>
                        <div class="form-grid three">
                            <label>SMTP host <input name="smtp_host" value="{{ $setting('email', 'smtp_host', 'mailpit') }}"></label>
                            <label>SMTP port <input type="number" name="smtp_port" value="{{ $setting('email', 'smtp_port', '1025') }}"></label>
                            <label>SMTP security
                                <select name="smtp_scheme">
                                    <option value="">Auto</option>
                                    <option value="smtp" @selected($setting('email', 'smtp_scheme') === 'smtp')>STARTTLS / standard SMTP</option>
                                    <option value="smtps" @selected($setting('email', 'smtp_scheme') === 'smtps')>SMTPS / SSL</option>
                                </select>
                            </label>
                            <label>SMTP username <input name="smtp_username" value="{{ $setting('email', 'smtp_username', '') }}"></label>
                            <label>SMTP password <input type="password" name="smtp_password" placeholder="Leave blank to keep current value"></label>
                        </div>
                    </div>

                    <div class="form-actions flush"><button class="button primary" type="submit">Save settings</button></div>
                </form>

                <form method="post" action="{{ route('admin.settings.test-email') }}" class="panel test-mail-card compact-form">
                    @csrf
                    <p class="eyebrow">Email test</p>
                    <h3>Send a test message</h3>
                    <p>Uses the saved SMTP values from this settings page.</p>
                    <label>Send to <input type="email" name="test_email" value="{{ auth()->user()->email }}" required></label>
                    <button class="button" type="submit">Send test email</button>
                </form>
            </div>
        </section>

        <section id="email-channels" class="settings-section">
            <div class="settings-section-header">
                <div>
                    <p class="eyebrow">Inbound email</p>
                    <h2>Email channels</h2>
                    <p class="section-subtitle">Map each mailbox or folder to a department and default help topic.</p>
                </div>
                <form method="post" action="{{ route('admin.email-channels.poll') }}">
                    @csrf
                    <button class="button" type="submit">Poll all now</button>
                </form>
            </div>

            <form method="post" action="{{ route('admin.email-channels.store') }}" class="inline-create email-channel-create">
                @csrf
                <input name="name" placeholder="Channel name" required>
                <input name="host" value="imappro.zoho.com" placeholder="IMAP host" required>
                <input type="number" name="port" value="993" placeholder="Port" required>
                <select name="encryption" aria-label="IMAP security">
                    <option value="ssl">SSL / IMAPS</option>
                    <option value="tls">STARTTLS</option>
                    <option value="none">None</option>
                </select>
                <input name="username" value="{{ $setting('general', 'support_email', '') }}" placeholder="Username" required>
                <input type="password" name="password" placeholder="Password" required>
                <input name="mailbox" value="INBOX" placeholder="Folder, e.g. INBOX/FMIS" required>
                <input name="processed_mailbox" placeholder="Processed folder">
                <select name="department_id" aria-label="Department" required>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}">{{ $department->name }}</option>
                    @endforeach
                </select>
                <select name="help_topic_id" aria-label="Default help topic">
                    <option value="">No default topic</option>
                    @foreach($helpTopics as $topic)
                        <option value="{{ $topic->id }}">{{ $topic->name }}</option>
                    @endforeach
                </select>
                <select name="mark_seen" aria-label="Mark seen">
                    <option value="1">Mark seen</option>
                    <option value="0">Leave unread</option>
                </select>
                <select name="active" aria-label="Channel status">
                    <option value="1">Active</option>
                    <option value="0">Disabled</option>
                </select>
                <button class="button" type="submit">Add channel</button>
            </form>

            <div class="admin-table email-channel-table">
                <div class="admin-table-head">
                    <span>Channel</span>
                    <span>Server</span>
                    <span>Login</span>
                    <span>Folder</span>
                    <span>Routing</span>
                    <span>Options</span>
                    <span>Last test</span>
                    <span></span>
                </div>
                @forelse($emailChannels as $channel)
                    <form id="email-channel-update-{{ $channel->id }}" method="post" action="{{ route('admin.email-channels.update', $channel) }}">
                        @csrf
                        @method('PATCH')
                    </form>
                    <form id="email-channel-delete-{{ $channel->id }}" method="post" action="{{ route('admin.email-channels.destroy', $channel) }}">
                        @csrf
                        @method('DELETE')
                    </form>
                    <form id="email-channel-test-{{ $channel->id }}" method="post" action="{{ route('admin.email-channels.test', $channel) }}">
                        @csrf
                    </form>
                    <form id="email-channel-poll-{{ $channel->id }}" method="post" action="{{ route('admin.email-channels.poll-one', $channel) }}">
                        @csrf
                    </form>
                    <div class="admin-table-row email-channel-row">
                        <input form="email-channel-update-{{ $channel->id }}" name="name" value="{{ $channel->name }}" required aria-label="Channel name">
                        <span class="compound-field">
                            <input form="email-channel-update-{{ $channel->id }}" name="host" value="{{ $channel->host }}" required aria-label="IMAP host">
                            <input form="email-channel-update-{{ $channel->id }}" type="number" name="port" value="{{ $channel->port }}" required aria-label="IMAP port">
                            <select form="email-channel-update-{{ $channel->id }}" name="encryption" aria-label="IMAP security">
                                <option value="ssl" @selected($channel->encryption === 'ssl')>SSL</option>
                                <option value="tls" @selected($channel->encryption === 'tls')>STARTTLS</option>
                                <option value="none" @selected($channel->encryption === 'none')>None</option>
                            </select>
                        </span>
                        <span class="compound-field">
                            <input form="email-channel-update-{{ $channel->id }}" name="username" value="{{ $channel->username }}" required aria-label="Username">
                            <input form="email-channel-update-{{ $channel->id }}" type="password" name="password" placeholder="Unchanged" aria-label="Password">
                        </span>
                        <span class="compound-field">
                            <input form="email-channel-update-{{ $channel->id }}" name="mailbox" value="{{ $channel->mailbox }}" required aria-label="Mailbox folder">
                            <input form="email-channel-update-{{ $channel->id }}" name="processed_mailbox" value="{{ $channel->processed_mailbox }}" placeholder="Processed folder" aria-label="Processed folder">
                        </span>
                        <span class="compound-field">
                            <select form="email-channel-update-{{ $channel->id }}" name="department_id" aria-label="Department">
                                @foreach($departments as $department)
                                    <option value="{{ $department->id }}" @selected($channel->department_id === $department->id)>{{ $department->name }}</option>
                                @endforeach
                            </select>
                            <select form="email-channel-update-{{ $channel->id }}" name="help_topic_id" aria-label="Default help topic">
                                <option value="">No default topic</option>
                                @foreach($helpTopics as $topic)
                                    <option value="{{ $topic->id }}" @selected($channel->help_topic_id === $topic->id)>{{ $topic->name }}</option>
                                @endforeach
                            </select>
                        </span>
                        <span class="compound-field">
                            <select form="email-channel-update-{{ $channel->id }}" name="mark_seen" aria-label="Mark seen">
                                <option value="1" @selected($channel->mark_seen)>Mark seen</option>
                                <option value="0" @selected(! $channel->mark_seen)>Leave unread</option>
                            </select>
                            <select form="email-channel-update-{{ $channel->id }}" name="active" aria-label="Status">
                                <option value="1" @selected($channel->active)>Active</option>
                                <option value="0" @selected(! $channel->active)>Disabled</option>
                            </select>
                        </span>
                        <span class="test-result {{ $channel->last_test_status === 'success' ? 'ok' : ($channel->last_test_status === 'failed' ? 'bad' : '') }}">
                            {{ $channel->last_test_status ? ucfirst($channel->last_test_status) : 'Not tested' }}
                            @if($channel->last_tested_at)
                                <small>{{ $channel->last_tested_at->diffForHumans() }}</small>
                            @endif
                            @if($channel->last_polled_at)
                                <small>Polled {{ $channel->last_polled_at->diffForHumans() }}</small>
                            @endif
                        </span>
                        <span class="row-actions stacked">
                            <button form="email-channel-update-{{ $channel->id }}" class="button slim" type="submit">Save</button>
                            <button form="email-channel-test-{{ $channel->id }}" class="button slim" type="submit">Test</button>
                            <button form="email-channel-poll-{{ $channel->id }}" class="button slim" type="submit">Poll</button>
                            <button form="email-channel-delete-{{ $channel->id }}" class="button slim danger" type="submit" onclick="return confirm('Delete this email channel?')">Delete</button>
                        </span>
                    </div>
                @empty
                    <div class="admin-table-empty">No inbound email channels configured.</div>
                @endforelse
            </div>
        </section>

        <section id="organisation" class="settings-section">
            <div class="settings-section-header">
                <div>
                    <p class="eyebrow">Organisation</p>
                    <h2>Departments</h2>
                </div>
            </div>

            <form method="post" action="{{ route('admin.departments.store') }}" class="inline-create">
                @csrf
                <input name="name" placeholder="Department name" required>
                <input type="email" name="email" placeholder="Department email / mailbox">
                <input name="description" placeholder="Short description">
                <button class="button" type="submit">Add department</button>
            </form>

            <div class="admin-table department-table">
                <div class="admin-table-head">
                    <span>Department</span>
                    <span>Email / mailbox</span>
                    <span>Description</span>
                    <span>Status</span>
                    <span></span>
                </div>
                @foreach($departments as $department)
                    <form id="department-update-{{ $department->id }}" method="post" action="{{ route('admin.departments.update', $department) }}">
                        @csrf
                        @method('PATCH')
                    </form>
                    <form id="department-delete-{{ $department->id }}" method="post" action="{{ route('admin.departments.destroy', $department) }}">
                        @csrf
                        @method('DELETE')
                    </form>
                    <div class="admin-table-row">
                        <input form="department-update-{{ $department->id }}" name="name" value="{{ $department->name }}" required aria-label="Department name">
                        <input form="department-update-{{ $department->id }}" type="email" name="email" value="{{ $department->email }}" aria-label="Department email">
                        <input form="department-update-{{ $department->id }}" name="description" value="{{ $department->description }}" aria-label="Department description">
                        <select form="department-update-{{ $department->id }}" name="active" aria-label="Department status">
                            <option value="1" @selected($department->active)>Active</option>
                            <option value="0" @selected(! $department->active)>Disabled</option>
                        </select>
                        <span class="row-actions">
                            <button form="department-update-{{ $department->id }}" class="button slim" type="submit">Save</button>
                            <button form="department-delete-{{ $department->id }}" class="button slim danger" type="submit" onclick="return confirm('Delete this department? This is only allowed when it is not used by tickets, topics, or agents.')">Delete</button>
                        </span>
                    </div>
                @endforeach
            </div>
        </section>

        <section id="people" class="settings-section">
            <div class="settings-section-header">
                <div>
                    <p class="eyebrow">People</p>
                    <h2>Agents and department movement</h2>
                </div>
            </div>

            <div class="subsection-title">
                <h3>Agent accounts</h3>
                <p>Create the login first. Department access is managed in the table below.</p>
            </div>
            <form method="post" action="{{ route('admin.agents.store') }}" class="inline-create agent-create">
                @csrf
                <input name="name" placeholder="Agent name" required>
                <input type="email" name="email" placeholder="Email address" required>
                <select name="role" aria-label="Role">
                    <option value="agent">Agent</option>
                    <option value="manager">Manager</option>
                    <option value="admin">Admin</option>
                </select>
                <select name="department_id" aria-label="Department">
                    <option value="">No department</option>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}">{{ $department->name }}</option>
                    @endforeach
                </select>
                <input type="password" name="password" placeholder="Temporary password" minlength="6" required>
                <button class="button" type="submit">Add agent</button>
            </form>

            <div class="admin-table agent-table">
                <div class="admin-table-head">
                    <span>Agent</span>
                    <span>Email</span>
                    <span>Role</span>
                    <span>Access</span>
                    <span>Status</span>
                    <span>Password</span>
                    <span></span>
                </div>
                @foreach($agents as $agent)
                    <form id="agent-update-{{ $agent->id }}" method="post" action="{{ route('admin.agents.update', $agent) }}">
                        @csrf
                        @method('PATCH')
                    </form>
                    <form id="agent-delete-{{ $agent->id }}" method="post" action="{{ route('admin.agents.destroy', $agent) }}">
                        @csrf
                        @method('DELETE')
                    </form>
                    <div class="admin-table-row">
                        <input form="agent-update-{{ $agent->id }}" name="name" value="{{ $agent->name }}" required aria-label="Agent name">
                        <input form="agent-update-{{ $agent->id }}" type="email" name="email" value="{{ $agent->email }}" required aria-label="Agent email">
                        <select form="agent-update-{{ $agent->id }}" name="role" aria-label="Agent role">
                            @foreach(['agent' => 'Agent', 'manager' => 'Manager', 'admin' => 'Admin'] as $value => $label)
                                <option value="{{ $value }}" @selected($agent->role === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="access-summary">
                            @forelse($agent->departments as $department)
                                <span>{{ $department->name }} <small>{{ $department->pivot->access_level }}</small></span>
                            @empty
                                <em>No department access</em>
                            @endforelse
                        </div>
                        <select form="agent-update-{{ $agent->id }}" name="active" aria-label="Agent status">
                            <option value="1" @selected($agent->active)>Active</option>
                            <option value="0" @selected(! $agent->active)>Disabled</option>
                        </select>
                        <input form="agent-update-{{ $agent->id }}" type="password" name="password" placeholder="Unchanged" minlength="6" aria-label="Agent password">
                        <span class="row-actions">
                            <button form="agent-update-{{ $agent->id }}" class="button slim" type="submit">Save</button>
                            <button form="agent-delete-{{ $agent->id }}" class="button slim danger" type="submit" onclick="return confirm('Delete this agent account? Existing ticket messages will remain, but the account will be removed.')">Delete</button>
                        </span>
                    </div>
                @endforeach
            </div>

            <div class="subsection-title">
                <h3>Department access</h3>
                <p>Add an agent to any department, then choose whether they are a member or department manager.</p>
            </div>
            <form method="post" action="{{ route('admin.department-access.store') }}" class="inline-create membership-create">
                @csrf
                <select name="user_id" aria-label="Agent" required>
                    @foreach($agents as $agent)
                        <option value="{{ $agent->id }}">{{ $agent->name }} - {{ ucfirst($agent->role) }}</option>
                    @endforeach
                </select>
                <select name="department_id" aria-label="Department" required>
                    @foreach($departments as $department)
                        <option value="{{ $department->id }}">{{ $department->name }}</option>
                    @endforeach
                </select>
                <select name="access_level" aria-label="Access level" required>
                    <option value="member">Member</option>
                    <option value="manager">Department manager</option>
                </select>
                <button class="button" type="submit">Add access</button>
            </form>

            <div class="admin-table membership-table">
                <div class="admin-table-head">
                    <span>Agent</span>
                    <span>Department</span>
                    <span>Access</span>
                    <span></span>
                </div>
                @forelse($memberships as $membership)
                    <form id="membership-update-{{ $membership->id }}" method="post" action="{{ route('admin.department-access.update', $membership) }}">
                        @csrf
                        @method('PATCH')
                    </form>
                    <form id="membership-delete-{{ $membership->id }}" method="post" action="{{ route('admin.department-access.destroy', $membership) }}">
                        @csrf
                        @method('DELETE')
                    </form>
                    <div class="admin-table-row">
                        <span>{{ $membership->user->name }} <small>{{ $membership->user->email }}</small></span>
                        <span>{{ $membership->department->name }}</span>
                        <select form="membership-update-{{ $membership->id }}" name="access_level" aria-label="Access level">
                            <option value="member" @selected($membership->access_level === 'member')>Member</option>
                            <option value="manager" @selected($membership->access_level === 'manager')>Department manager</option>
                        </select>
                        <span class="row-actions">
                            <button form="membership-update-{{ $membership->id }}" class="button slim" type="submit">Save</button>
                            <button form="membership-delete-{{ $membership->id }}" class="button slim danger" type="submit" onclick="return confirm('Remove this department access?')">Remove</button>
                        </span>
                    </div>
                @empty
                    <div class="admin-table-empty">No department access assigned.</div>
                @endforelse
            </div>
        </section>

        <section id="reference" class="settings-section">
            <div class="settings-section-header">
                <div>
                    <p class="eyebrow">Reference</p>
                    <h2>Help topics and SLA reference</h2>
                </div>
            </div>
            <section class="settings-section">
                <form method="post" action="{{ route('admin.help-topics.store') }}" class="inline-create topic-create">
                    @csrf
                    <input name="name" placeholder="Help topic name" required>
                    <select name="department_id" aria-label="Department" required>
                        @foreach($departments as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                    <select name="priority_id" aria-label="Priority" required>
                        @foreach($priorities as $priority)
                            <option value="{{ $priority->id }}">{{ $priority->name }}</option>
                        @endforeach
                    </select>
                    <select name="sla_plan_id" aria-label="SLA plan">
                        <option value="">No SLA</option>
                        @foreach($slaPlans as $slaPlan)
                            <option value="{{ $slaPlan->id }}">{{ $slaPlan->name }}</option>
                        @endforeach
                    </select>
                    <select name="active" aria-label="Topic status">
                        <option value="1">Active</option>
                        <option value="0">Disabled</option>
                    </select>
                    <button class="button" type="submit">Add topic</button>
                </form>

                <div class="admin-table topic-table">
                    <div class="admin-table-head">
                        <span>Topic</span>
                        <span>Department</span>
                        <span>Priority</span>
                        <span>SLA</span>
                        <span>Status</span>
                        <span></span>
                    </div>
                    @foreach($helpTopics as $topic)
                        <form id="topic-update-{{ $topic->id }}" method="post" action="{{ route('admin.help-topics.update', $topic) }}">
                            @csrf
                            @method('PATCH')
                        </form>
                        <form id="topic-delete-{{ $topic->id }}" method="post" action="{{ route('admin.help-topics.destroy', $topic) }}">
                            @csrf
                            @method('DELETE')
                        </form>
                        <div class="admin-table-row">
                            <input form="topic-update-{{ $topic->id }}" name="name" value="{{ $topic->name }}" required aria-label="Help topic name">
                            <select form="topic-update-{{ $topic->id }}" name="department_id" aria-label="Help topic department" required>
                                @foreach($departments as $department)
                                    <option value="{{ $department->id }}" @selected($topic->department_id === $department->id)>{{ $department->name }}</option>
                                @endforeach
                            </select>
                            <select form="topic-update-{{ $topic->id }}" name="priority_id" aria-label="Help topic priority" required>
                                @foreach($priorities as $priority)
                                    <option value="{{ $priority->id }}" @selected($topic->priority_id === $priority->id)>{{ $priority->name }}</option>
                                @endforeach
                            </select>
                            <select form="topic-update-{{ $topic->id }}" name="sla_plan_id" aria-label="Help topic SLA plan">
                                <option value="">No SLA</option>
                                @foreach($slaPlans as $slaPlan)
                                    <option value="{{ $slaPlan->id }}" @selected($topic->sla_plan_id === $slaPlan->id)>{{ $slaPlan->name }}</option>
                                @endforeach
                            </select>
                            <select form="topic-update-{{ $topic->id }}" name="active" aria-label="Help topic status">
                                <option value="1" @selected($topic->active)>Active</option>
                                <option value="0" @selected(! $topic->active)>Disabled</option>
                            </select>
                            <span class="row-actions">
                                <button form="topic-update-{{ $topic->id }}" class="button slim" type="submit">Save</button>
                                <button form="topic-delete-{{ $topic->id }}" class="button slim danger" type="submit" onclick="return confirm('Delete this help topic? This is only allowed when it has no tickets.')">Delete</button>
                            </span>
                        </div>
                    @endforeach
                </div>
            </section>

            <div class="reference-grid">
                <section class="panel">
                    <h3>SLA plans</h3>
                    <table class="compact-table">
                        <thead><tr><th>Name</th><th>Response</th><th>Resolution</th><th>Status</th></tr></thead>
                        <tbody>
                            @foreach($slaPlans as $slaPlan)
                                <tr><td>{{ $slaPlan->name }}</td><td>{{ $slaPlan->response_hours }}h</td><td>{{ $slaPlan->resolution_hours }}h</td><td>{{ $slaPlan->active ? 'Active' : 'Disabled' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            </div>
        </section>
    </div>
</div>
@endsection
