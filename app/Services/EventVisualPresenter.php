<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class EventVisualPresenter
{
    private const DUMMY_IMAGES = [
        '/images/events/dummy-1.svg',
        '/images/events/dummy-2.svg',
        '/images/events/dummy-3.svg',
    ];

    public function __construct(private readonly EventLocationResolver $locations) {}

    /**
     * @return array<string, mixed>
     */
    public function present(Event $event): array
    {
        $payload = $event->payload ?? [];
        $location = $this->locations->resolve($event->latitude, $event->longitude);
        $startsAt = $event->created_time
            ? Carbon::createFromTimestampUTC((int) $event->created_time)->setTimezone($location['timezone'])
            : null;

        return [
            'id' => $event->id,
            'type' => $event->type,
            'status' => $event->status,
            'title' => data_get($payload, 'name', Str::headline($event->type).' Event'),
            'description' => data_get($payload, 'description', 'A live event with details coming soon.'),
            'location' => $location,
            'starts_at' => [
                'timestamp' => $event->created_time,
                'iso' => $startsAt?->toIso8601String(),
                'date' => $startsAt?->format('M j, Y'),
                'time' => $startsAt?->format('g:i A T'),
                'display' => $startsAt?->format('M j, Y \a\t g:i A T') ?? 'Date TBA',
            ],
            'images' => $this->imagesFor($event),
            'attendee_count' => (int) ($event->attendees_count ?? 0),
            'price' => data_get($payload, 'pricing.min_price'),
            'venue' => data_get($payload, 'venue.name'),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function imagesFor(Event $event): array
    {
        $images = array_values(array_filter($event->images ?? []));

        if (count($images) >= 2) {
            return $images;
        }

        $offset = abs(crc32($event->id)) % count(self::DUMMY_IMAGES);
        $fallbacks = [
            self::DUMMY_IMAGES[$offset],
            self::DUMMY_IMAGES[($offset + 1) % count(self::DUMMY_IMAGES)],
        ];

        return array_values(array_unique([...$images, ...$fallbacks]));
    }
}
