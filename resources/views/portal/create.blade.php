@extends('layouts.app')

@section('content')
<section class="panel request-panel">
    <div class="section-heading">
        <p class="eyebrow">New request</p>
        <h1>Submit a support ticket</h1>
    </div>
    <form method="post" action="{{ route('portal.ticket.store') }}" enctype="multipart/form-data" class="form-grid">
        @csrf
        <label>Name <input name="name" value="{{ old('name') }}" required></label>
        <label>Email <input type="email" name="email" value="{{ old('email') }}" required></label>
        <label>Phone <input name="phone" value="{{ old('phone') }}"></label>
        <label>Help topic
            <select name="help_topic_id" required>
                <option value="">Select a topic</option>
                @foreach($helpTopics as $topic)
                    <option value="{{ $topic->id }}" @selected(old('help_topic_id') == $topic->id)>{{ $topic->name }} - {{ $topic->department->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="wide">Subject <input name="subject" value="{{ old('subject') }}" required maxlength="180"></label>
        <label class="wide">Description <textarea name="body" rows="5" required>{{ old('body') }}</textarea></label>
        <label class="wide">Attachments <input type="file" name="attachments[]" multiple></label>
        <div class="wide form-actions"><button class="button primary" type="submit">Submit ticket</button></div>
    </form>
</section>
@endsection
