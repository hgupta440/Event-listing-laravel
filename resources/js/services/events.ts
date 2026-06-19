const EVENT_LIST_ENDPOINT = '/events/data';
const EVENT_CALENDAR_ENDPOINT = '/events/data/calendar';

export interface EventFilterOption {
    slug: string;
    label: string;
}

export interface EventVisualFilters {
    status: string | null;
    type: string | null;
    search: string | null;
    from: string | null;
    to: string | null;
    location: string | null;
}

export interface EventVisualItem {
    id: string;
    type: string;
    status: string;
    created_time: number | null;
    user: { id: number; name: string } | null;
    title: string;
    description: string;
    venue: string | null;
    price: string | number | null;
    attendee_count: number;
    images: string[];
    location: {
        label: string;
        slug: string | null;
        timezone: string;
        coordinates: {
            latitude: number | null;
            longitude: number | null;
        };
    };
    starts_at: {
        timestamp: number | null;
        iso: string | null;
        date: string | null;
        time: string | null;
        display: string;
    };
}

export interface EventVisualResponse {
    data: EventVisualItem[];
    current_page: number;
    last_page: number;
    total: number;
    stats: {
        ms: number;
        bytes: number;
    };
}

export interface EventCalendarDay {
    date: string;
    day_number: number;
    in_month: boolean;
    is_today: boolean;
    count: number;
    events: EventVisualItem[];
}

export interface EventCalendarResponse {
    month: {
        value: string;
        label: string;
        previous: string;
        next: string;
    };
    days: EventCalendarDay[];
    total: number;
}

export type EventListQuery = Partial<EventVisualFilters> & {
    page?: number;
    per_page?: number;
};

interface AttendancePayload {
    name: string;
    email: string;
}

export async function fetchEventList(query: EventListQuery) {
    return fetchJson<EventVisualResponse>(
        `${EVENT_LIST_ENDPOINT}?${buildEventListParams(query).toString()}`,
        'Unable to load events right now.',
    );
}

export async function fetchEventCalendar(
    month: string,
    filters: Partial<EventVisualFilters>,
) {
    return fetchJson<EventCalendarResponse>(
        `${EVENT_CALENDAR_ENDPOINT}?${buildEventCalendarParams(month, filters).toString()}`,
        'Unable to load the calendar right now.',
    );
}

export async function submitAttendance(
    eventId: string,
    payload: AttendancePayload,
) {
    const response = await fetch(`/events/${eventId}/attendees`, {
        method: 'POST',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': decodeURIComponent(readCookie('XSRF-TOKEN') ?? ''),
        },
        body: JSON.stringify(payload),
    });

    if (!response.ok) {
        throw new Error(
            'Unable to add attendee. Please check the form and try again.',
        );
    }

    return response.json() as Promise<{
        created: boolean;
        attendee_count: number;
    }>;
}

function buildEventListParams(query: EventListQuery) {
    const params = new URLSearchParams();

    setParam(params, 'page', query.page);
    setParam(params, 'per_page', query.per_page);
    appendFilters(params, query);

    return params;
}

function buildEventCalendarParams(
    month: string,
    filters: Partial<EventVisualFilters>,
) {
    const params = new URLSearchParams({ month });

    appendFilters(params, filters);

    return params;
}

function appendFilters(
    params: URLSearchParams,
    filters: Partial<EventVisualFilters>,
) {
    setParam(params, 'status', filters.status);
    setParam(params, 'type', filters.type);
    setParam(params, 'search', filters.search);
    setParam(params, 'from', filters.from);
    setParam(params, 'to', filters.to);
    setParam(params, 'location', filters.location);
}

function setParam(
    params: URLSearchParams,
    key: string,
    value: number | string | null | undefined,
) {
    if (value !== null && value !== undefined && value !== '') {
        params.set(key, String(value));
    }
}

async function fetchJson<T>(url: string, fallbackMessage: string) {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        throw new Error(fallbackMessage);
    }

    return response.json() as Promise<T>;
}

function readCookie(name: string) {
    return document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith(`${name}=`))
        ?.split('=')
        .slice(1)
        .join('=');
}
