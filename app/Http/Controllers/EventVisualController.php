<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\EventLocationResolver;
use App\Services\EventVisualPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EventVisualController extends Controller
{
    private const STATUSES = ['draft', 'published', 'cancelled', 'sold_out'];

    private const TYPES = ['concert', 'conference', 'meetup', 'workshop', 'festival', 'sports', 'networking', 'exhibition'];

    public function __construct(
        private readonly EventLocationResolver $locations,
        private readonly EventVisualPresenter $presenter,
    ) {}

    public function visualOne(Request $request): Response
    {
        return $this->renderVisual('Events/VisualOne', $request);
    }

    public function visualTwo(Request $request): Response
    {
        return $this->renderVisual('Events/VisualTwo', $request);
    }

    public function data(Request $request): JsonResponse
    {
        $start = microtime(true);
        $locationSlugs = array_column($this->locations->options(), 'slug');

        $validated = $request->validate([
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'type' => ['nullable', Rule::in(self::TYPES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'location' => ['nullable', Rule::in($locationSlugs)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 24);
        $bounds = $this->locations->boundsForSlug($validated['location'] ?? null);

        $events = Event::query()
            ->select([
                'id',
                'type',
                'status',
                'created_time',
                'latitude',
                'longitude',
                'payload',
                'images',
            ])
            ->withCount('attendees')
            ->when($validated['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($validated['type'] ?? null, fn ($query, string $type) => $query->where('type', $type))
            ->when($validated['from'] ?? null, fn ($query, string $from) => $query->where('created_time', '>=', Carbon::parse($from, 'UTC')->startOfDay()->timestamp))
            ->when($validated['to'] ?? null, fn ($query, string $to) => $query->where('created_time', '<=', Carbon::parse($to, 'UTC')->endOfDay()->timestamp))
            ->when($bounds, function ($query, array $bounds) {
                $query
                    ->whereBetween('latitude', [$bounds['lat_min'], $bounds['lat_max']])
                    ->whereBetween('longitude', [$bounds['lng_min'], $bounds['lng_max']]);
            })
            ->orderBy('created_time')
            ->paginate($perPage)
            ->withQueryString()
            ->through(fn (Event $event): array => $this->presenter->present($event));

        return response()->json([
            'data' => $events->items(),
            'current_page' => $events->currentPage(),
            'last_page' => $events->lastPage(),
            'total' => $events->total(),
            'filters' => $validated,
            'stats' => [
                'ms' => (int) round((microtime(true) - $start) * 1000),
                'bytes' => strlen((string) json_encode($events->items())),
            ],
        ]);
    }

    private function renderVisual(string $component, Request $request): Response
    {
        return Inertia::render($component, [
            'filters' => [
                'status' => $request->input('status'),
                'type' => $request->input('type'),
                'from' => $request->input('from', now()->toDateString()),
                'to' => $request->input('to'),
                'location' => $request->input('location'),
            ],
            'statuses' => self::STATUSES,
            'types' => self::TYPES,
            'locations' => $this->locations->options(),
        ]);
    }
}
