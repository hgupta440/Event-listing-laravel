import { computed, reactive, ref } from 'vue';

export interface EventFilterOption {
    slug: string;
    label: string;
}

export interface EventVisualFilters {
    status: string | null;
    type: string | null;
    from: string | null;
    to: string | null;
    location: string | null;
}

export interface EventVisualItem {
    id: string;
    type: string;
    status: string;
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

interface EventVisualResponse {
    data: EventVisualItem[];
    current_page: number;
    last_page: number;
    total: number;
    stats: {
        ms: number;
        bytes: number;
    };
}

interface AttendancePayload {
    name: string;
    email: string;
}

export function useEventVisualBrowser(
    endpoint: string,
    initialFilters: EventVisualFilters,
) {
    const filters = reactive({
        status: initialFilters.status ?? '',
        type: initialFilters.type ?? '',
        from: initialFilters.from ?? '',
        to: initialFilters.to ?? '',
        location: initialFilters.location ?? '',
    });

    const rows = ref<EventVisualItem[]>([]);
    const page = ref(0);
    const lastPage = ref<number | null>(null);
    const total = ref<number | null>(null);
    const loading = ref(false);
    const hasLoadedOnce = ref(false);
    const error = ref('');

    const hasMore = computed(
        () => lastPage.value === null || page.value < lastPage.value,
    );

    async function loadMore() {
        if (loading.value || !hasMore.value) {
            return;
        }

        loading.value = true;
        error.value = '';

        const params = new URLSearchParams({
            page: String(page.value + 1),
            per_page: '24',
        });

        if (filters.status) {
            params.set('status', filters.status);
        }

        if (filters.type) {
            params.set('type', filters.type);
        }

        if (filters.from) {
            params.set('from', filters.from);
        }

        if (filters.to) {
            params.set('to', filters.to);
        }

        if (filters.location) {
            params.set('location', filters.location);
        }

        try {
            const response = await fetch(`${endpoint}?${params.toString()}`, {
                headers: { Accept: 'application/json' },
            });

            if (!response.ok) {
                throw new Error('Unable to load events right now.');
            }

            const payload = (await response.json()) as EventVisualResponse;

            rows.value.push(...payload.data);
            page.value = payload.current_page;
            lastPage.value = payload.last_page;
            total.value = payload.total;
            hasLoadedOnce.value = true;
        } catch (loadError) {
            error.value =
                loadError instanceof Error
                    ? loadError.message
                    : 'Unable to load events right now.';
        } finally {
            loading.value = false;
        }
    }

    function applyFilters() {
        rows.value = [];
        page.value = 0;
        lastPage.value = null;
        total.value = null;
        hasLoadedOnce.value = false;
        loadMore();
    }

    function incrementAttendeeCount(eventId: string) {
        const event = rows.value.find((row) => row.id === eventId);

        if (event) {
            event.attendee_count += 1;
        }
    }

    return {
        filters,
        rows,
        page,
        total,
        loading,
        hasLoadedOnce,
        hasMore,
        error,
        loadMore,
        applyFilters,
        incrementAttendeeCount,
    };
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

export function badgeVariant(status: string) {
    switch (status) {
        case 'published':
            return 'default';
        case 'cancelled':
            return 'destructive';
        case 'sold_out':
            return 'secondary';
        default:
            return 'outline';
    }
}

function readCookie(name: string) {
    return document.cookie
        .split('; ')
        .find((cookie) => cookie.startsWith(`${name}=`))
        ?.split('=')
        .slice(1)
        .join('=');
}
