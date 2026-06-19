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
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'type' => ['nullable', Rule::in(self::TYPES)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'location' => ['nullable', Rule::in($locationSlugs)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 24);
        $bounds = $this->locations->boundsForSlug($validated['location'] ?? null);

        $query = Event::query()
            ->select([
                'id',
                'user_id',
                'type',
                'status',
                'created_time',
                'latitude',
                'longitude',
                'payload',
                'images',
            ])
            ->with('user:id,name')
            ->withCount('attendees');

        if ($search = $validated['search'] ?? null) {
            $query->where('payload', 'like', '%'.$search.'%');
        }

        if ($status = $validated['status'] ?? null) {
            $query->where('status', $status);
        }

        if ($type = $validated['type'] ?? null) {
            $query->where('type', $type);
        }

        if ($from = $validated['from'] ?? null) {
            $query->where('created_time', '>=', Carbon::parse($from, 'UTC')->startOfDay()->timestamp);
        }

        if ($to = $validated['to'] ?? null) {
            $query->where('created_time', '<=', Carbon::parse($to, 'UTC')->endOfDay()->timestamp);
        }

        if ($bounds) {
            $query
                ->whereBetween('latitude', [$bounds['lat_min'], $bounds['lat_max']])
                ->whereBetween('longitude', [$bounds['lng_min'], $bounds['lng_max']]);
        }

        $events = $query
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

    public function calendarData(Request $request): JsonResponse
    {
        $start = microtime(true);
        $locationSlugs = array_column($this->locations->options(), 'slug');

        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'type' => ['nullable', Rule::in(self::TYPES)],
            'location' => ['nullable', Rule::in($locationSlugs)],
        ]);

        $month = Carbon::createFromFormat('Y-m-d', ($validated['month'] ?? now('UTC')->format('Y-m')).'-01', 'UTC');
        $calendarStart = $month->copy()->startOfMonth()->startOfWeek(Carbon::SUNDAY);
        $calendarEnd = $month->copy()->endOfMonth()->endOfWeek(Carbon::SATURDAY);
        $bounds = $this->locations->boundsForSlug($validated['location'] ?? null);

        $dateExpression = match (Event::query()->getConnection()->getDriverName()) {
            'mysql', 'mariadb' => 'date(from_unixtime(created_time))',
            'pgsql' => "to_char(to_timestamp(created_time), 'YYYY-MM-DD')",
            default => "date(created_time, 'unixepoch')",
        };

        $counts = $this->calendarQuery($calendarStart, $calendarEnd, $validated, $bounds)
            ->selectRaw("{$dateExpression} as day, count(*) as aggregate")
            ->groupBy('day')
            ->pluck('aggregate', 'day');

        $days = [];
        $cursor = $calendarStart->copy();

        while ($cursor->lte($calendarEnd)) {
            $day = $cursor->toDateString();
            $count = (int) ($counts[$day] ?? 0);

            $days[] = [
                'date' => $day,
                'day_number' => $cursor->day,
                'in_month' => $cursor->month === $month->month,
                'is_today' => $cursor->isSameDay(now('UTC')),
                'count' => $count,
                'events' => $count > 0
                    ? $this->calendarQuery($cursor->copy()->startOfDay(), $cursor->copy()->endOfDay(), $validated, $bounds)
                        ->select(['id', 'type', 'status', 'created_time', 'latitude', 'longitude', 'payload', 'images'])
                        ->withCount('attendees')
                        ->orderBy('created_time')
                        ->limit(3)
                        ->get()
                        ->map(fn (Event $event): array => $this->presenter->present($event))
                        ->values()
                    : [],
            ];

            $cursor->addDay();
        }

        return response()->json([
            'month' => [
                'value' => $month->format('Y-m'),
                'label' => $month->format('F Y'),
                'previous' => $month->copy()->subMonthNoOverflow()->format('Y-m'),
                'next' => $month->copy()->addMonthNoOverflow()->format('Y-m'),
            ],
            'days' => $days,
            'total' => (int) $counts->sum(),
            'filters' => $validated,
            'stats' => [
                'ms' => (int) round((microtime(true) - $start) * 1000),
            ],
        ]);
    }

    private function renderVisual(string $component, Request $request): Response
    {
        return Inertia::render($component, [
            'filters' => [
                'status' => $request->input('status'),
                'type' => $request->input('type'),
                'search' => $request->input('search'),
                'from' => $request->input('from', now()->toDateString()),
                'to' => $request->input('to'),
                'location' => $request->input('location'),
            ],
            'statuses' => self::STATUSES,
            'types' => self::TYPES,
            'locations' => $this->locations->options(),
        ]);
    }

    private function calendarQuery(Carbon $from, Carbon $to, array $validated, ?array $bounds)
    {
        $query = Event::query()
            ->whereBetween('created_time', [$from->timestamp, $to->timestamp]);

        if ($search = $validated['search'] ?? null) {
            $query->where('payload', 'like', '%'.$search.'%');
        }

        if ($status = $validated['status'] ?? null) {
            $query->where('status', $status);
        }

        if ($type = $validated['type'] ?? null) {
            $query->where('type', $type);
        }

        if ($bounds) {
            $query
                ->whereBetween('latitude', [$bounds['lat_min'], $bounds['lat_max']])
                ->whereBetween('longitude', [$bounds['lng_min'], $bounds['lng_max']]);
        }

        return $query;
    }
}
