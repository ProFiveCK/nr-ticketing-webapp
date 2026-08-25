@extends('layouts.app')

@section('content')
<section class="hero home-hero">
    <div>
        <p class="eyebrow">FMIS Team</p>
        <h1>Welcome to Department of Finance Helpdesk</h1>
        <p>To streamline support requests and better serve you, the Department of Finance uses a support ticket system. Every request is assigned a unique ticket number that you can use to track progress and responses online.</p>
        <p>For your reference, the helpdesk keeps a complete archive and history of your support requests. A valid email address is required to submit a ticket.</p>
        <p class="signoff">Thank you,<br>FMIS Team</p>
        <div class="actions">
            <a class="button primary" href="{{ route('portal.ticket.create') }}">Submit a ticket</a>
            <a class="button" href="{{ route('login') }}">Agent workspace</a>
        </div>
    </div>
    <div class="status-panel">
        <h2>Support desk</h2>
        <dl>
            <div><dt>Ticket number</dt><dd>Track every request online</dd></div>
            <div><dt>Email required</dt><dd>Used for updates and verification</dd></div>
            <div><dt>Managed by</dt><dd>Department of Finance FMIS Team</dd></div>
        </dl>
    </div>
</section>
@endsection
