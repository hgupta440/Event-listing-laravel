import { computed, reactive, ref } from 'vue';
import { fetchEventList } from '@/services/events';
import type { EventVisualFilters, EventVisualItem } from '@/services/events';

export {
    fetchEventCalendar,
    fetchEventList,
    submitAttendance,
} from '@/services/events';
export type {
    EventCalendarDay,
    EventFilterOption,
    EventVisualFilters,
    EventVisualItem,
} from '@/services/events';

export function useEventVisualBrowser(initialFilters: EventVisualFilters) {
    const filters = reactive({
        status: initialFilters.status ?? '',
        type: initialFilters.type ?? '',
        search: initialFilters.search ?? '',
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

        try {
            const payload = await fetchEventList({
                ...filters,
                page: page.value + 1,
                per_page: 24,
            });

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
