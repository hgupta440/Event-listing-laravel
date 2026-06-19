<?php

namespace App\Http\Controllers;

use App\Mail\EventAttendanceConfirmed;
use App\Models\Event;
use App\Models\EventAttendee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class EventAttendeeController extends Controller
{
    public function store(Request $request, Event $event): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        $attendee = EventAttendee::query()->firstOrCreate(
            [
                'event_id' => $event->id,
                'email' => mb_strtolower($validated['email']),
            ],
            [
                'name' => $validated['name'],
            ],
        );

        if (! $attendee->wasRecentlyCreated && $attendee->name !== $validated['name']) {
            $attendee->update(['name' => $validated['name']]);
        }

        if ($attendee->wasRecentlyCreated) {
            Mail::to($attendee->email)->send(new EventAttendanceConfirmed($attendee));
        }

        return response()->json([
            'attendee' => [
                'id' => $attendee->id,
                'name' => $attendee->name,
                'email' => $attendee->email,
            ],
            'created' => $attendee->wasRecentlyCreated,
            'attendee_count' => $event->attendees()->count(),
        ], $attendee->wasRecentlyCreated ? 201 : 200);
    }
}
