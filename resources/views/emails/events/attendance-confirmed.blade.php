<p>Hi {{ $attendee->name }},</p>

<p>You are on the attendee list for <strong>{{ $eventTitle }}</strong>.</p>

<p>
    <strong>When:</strong> {{ $eventTime }}<br>
    <strong>Where:</strong> {{ $eventLocation }}
</p>

<p>
    <a href="{{ $eventUrl }}">View event details</a>
</p>

<p>We will send reminders as the event gets closer.</p>
