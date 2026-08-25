@extends('layouts.app')

@section('content')
<section class="section-heading compact-heading">
    <p class="eyebrow">Agent workspace</p>
    <h1>Dashboard</h1>
</section>
<section class="metrics">
    <a href="{{ route('agent.tickets.index', ['status' => 'open']) }}"><strong>{{ $openCount }}</strong><span>Open</span></a>
    <a href="{{ route('agent.tickets.index', ['status' => 'overdue']) }}"><strong>{{ $overdueCount }}</strong><span>Overdue</span></a>
    <a href="{{ route('agent.tickets.index', ['status' => 'my']) }}"><strong>{{ $myCount }}</strong><span>Assigned to me</span></a>
    <a href="{{ route('agent.tickets.index', ['status' => 'closed']) }}"><strong>{{ $closedToday }}</strong><span>Closed today</span></a>
</section>
@include('agent.partials.ticket-table', ['tickets' => $tickets])
@endsection
