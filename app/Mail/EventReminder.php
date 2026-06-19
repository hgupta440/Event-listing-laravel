<?php

namespace App\Mail;

use App\Models\EventAttendee;
use App\Services\EventLocationResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

class EventReminder extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public EventAttendee $attendee,
        public string $reminderWindow,
    ) {
        $this->attendee->loadMissing('event');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Reminder: '.$this->eventTitle().' is coming up in '.$this->reminderWindow,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.events.reminder',
            with: $this->viewData(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function viewData(): array
    {
        $event = $this->attendee->event;
        $location = app(EventLocationResolver::class)->resolve($event->latitude, $event->longitude);
        $startsAt = $event->created_time
            ? Carbon::createFromTimestampUTC((int) $event->created_time)->setTimezone($location['timezone'])
            : null;

        return [
            'attendee' => $this->attendee,
            'event' => $event,
            'eventTitle' => $this->eventTitle(),
            'eventLocation' => $location['label'],
            'eventTime' => $startsAt?->format('M j, Y \a\t g:i A T') ?? 'Date TBA',
            'eventUrl' => route('events.show', $event),
            'reminderWindow' => $this->reminderWindow,
        ];
    }

    private function eventTitle(): string
    {
        return data_get($this->attendee->event->payload, 'name', 'Your event');
    }
}
