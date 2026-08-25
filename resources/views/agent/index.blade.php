@extends('layouts.app')

@section('content')
<section class="section-heading">
    <p class="eyebrow">Queues</p>
    <h1>{{ ucfirst($status) }} tickets</h1>
</section>
<div class="tabs">
    @foreach(['open', 'answered', 'my', 'overdue', 'closed', 'all'] as $tab)
        <a @class(['active' => $status === $tab]) href="{{ route('agent.tickets.index', ['status' => $tab]) }}">{{ ucfirst($tab) }}</a>
    @endforeach
</div>
@include('agent.partials.ticket-table', ['tickets' => $tickets])
<div class="pagination">{{ $tickets->links() }}</div>
@endsection
