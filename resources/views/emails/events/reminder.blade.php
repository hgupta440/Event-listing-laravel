<p>Hi {{ $attendee->name }},</p>

<p>
    This is your {{ $reminderWindow }} reminder for
    <strong>{{ $eventTitle }}</strong>.
</p>

<p>
    <strong>When:</strong> {{ $eventTime }}<br>
    <strong>Where:</strong> {{ $eventLocation }}
</p>

<p>
    <a href="{{ $eventUrl }}">View event details</a>
</p>
