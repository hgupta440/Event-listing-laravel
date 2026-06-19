<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    reactive,
    ref,
} from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    badgeVariant,
    fetchEventCalendar,
    fetchEventList,
    submitAttendance,
} from './visual';
import type {
    EventCalendarDay,
    EventFilterOption,
    EventVisualFilters,
    EventVisualItem,
} from './visual';

const props = defineProps<{
    filters: EventVisualFilters;
    statuses: string[];
    types: string[];
    locations: EventFilterOption[];
}>();

const today = new Date();
const selectedMonth = ref(
    props.filters.from?.slice(0, 7) ??
        `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}`,
);
const filters = reactive({
    location: props.filters.location ?? '',
    status: props.filters.status ?? '',
    type: props.filters.type ?? '',
    search: props.filters.search ?? '',
});
const monthLabel = ref('');
const previousMonth = ref('');
const nextMonth = ref('');
const days = ref<EventCalendarDay[]>([]);
const total = ref(0);
const loading = ref(false);
const error = ref('');
const selectedEvent = ref<EventVisualItem | null>(null);
const selectedDay = ref('');
const dayEvents = ref<EventVisualItem[]>([]);
const dayEventsOpen = ref(false);
const dayEventsLoading = ref(false);
const dayEventsError = ref('');
const dayEventsPage = ref(0);
const dayEventsLastPage = ref<number | null>(null);
const dayEventsTotal = ref(0);
const dayEventsSentinel = ref<HTMLElement | null>(null);
let dayEventsObserver: IntersectionObserver | null = null;
const showingAttendanceForm = ref(false);
const registering = ref(false);
const registrationMessage = ref('');
const registrationError = ref('');
const attendeeForm = reactive({
    name: '',
    email: '',
});

const weekdays = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

const selectedLocationLabel = computed(() => {
    if (!filters.location) {
        return 'All locations';
    }

    return (
        props.locations.find((location) => location.slug === filters.location)
            ?.label ?? 'Selected location'
    );
});

const busyDays = computed(() =>
    [...days.value]
        .filter((day) => day.count > 0)
        .sort((a, b) => b.count - a.count)
        .slice(0, 5),
);
const selectedDayLabel = computed(() => formatCalendarDate(selectedDay.value));

function formatCalendarDate(value: string) {
    const [year, month, day] = value.split('-').map(Number);

    if (!year || !month || !day) {
        return value;
    }

    return new Intl.DateTimeFormat('en-US', {
        month: 'long',
        day: 'numeric',
        year: 'numeric',
    }).format(new Date(year, month - 1, day));
}

async function loadCalendar() {
    loading.value = true;
    error.value = '';

    try {
        const payload = await fetchEventCalendar(selectedMonth.value, filters);

        days.value = payload.days;
        total.value = payload.total;
        monthLabel.value = payload.month.label;
        previousMonth.value = payload.month.previous;
        nextMonth.value = payload.month.next;
    } catch (loadError) {
        error.value =
            loadError instanceof Error
                ? loadError.message
                : 'Unable to load the calendar right now.';
    } finally {
        loading.value = false;
    }
}

function goToMonth(month: string) {
    selectedMonth.value = month;
    loadCalendar();
}

function applyFilters() {
    loadCalendar();
}

function openEventDetails(event: EventVisualItem) {
    selectedEvent.value = event;
    showingAttendanceForm.value = false;
    attendeeForm.name = '';
    attendeeForm.email = '';
    registrationMessage.value = '';
    registrationError.value = '';
}

function showAttendanceForm() {
    showingAttendanceForm.value = true;
}

async function loadDayEventsPage() {
    if (
        dayEventsLoading.value ||
        (dayEventsLastPage.value !== null &&
            dayEventsPage.value >= dayEventsLastPage.value)
    ) {
        return;
    }

    dayEventsLoading.value = true;
    dayEventsError.value = '';

    try {
        const payload = await fetchEventList({
            ...filters,
            from: selectedDay.value,
            to: selectedDay.value,
            page: dayEventsPage.value + 1,
            per_page: 50,
        });

        dayEvents.value.push(...payload.data);
        dayEventsPage.value = payload.current_page;
        dayEventsLastPage.value = payload.last_page;
        dayEventsTotal.value = payload.total;
    } catch (loadError) {
        dayEventsError.value =
            loadError instanceof Error
                ? loadError.message
                : 'Unable to load events for this day.';
    } finally {
        dayEventsLoading.value = false;
    }
}

async function openDayEvents(day: EventCalendarDay) {
    selectedDay.value = day.date;
    dayEvents.value = [];
    dayEventsPage.value = 0;
    dayEventsLastPage.value = null;
    dayEventsTotal.value = day.count;
    dayEventsError.value = '';
    dayEventsOpen.value = true;

    await nextTick();

    dayEventsObserver?.disconnect();
    dayEventsObserver = new IntersectionObserver(
        (entries) => {
            if (entries[0]?.isIntersecting) {
                loadDayEventsPage();
            }
        },
        { rootMargin: '500px' },
    );

    if (dayEventsSentinel.value) {
        dayEventsObserver.observe(dayEventsSentinel.value);
    }

    loadDayEventsPage();
}

async function registerInterest() {
    if (!selectedEvent.value) {
        return;
    }

    registering.value = true;
    registrationError.value = '';
    registrationMessage.value = '';

    try {
        const result = await submitAttendance(
            selectedEvent.value.id,
            attendeeForm,
        );

        if (result.created) {
            for (const day of days.value) {
                const event = day.events.find(
                    (candidate) => candidate.id === selectedEvent.value?.id,
                );

                if (event) {
                    event.attendee_count += 1;
                    break;
                }
            }
        }

        registrationMessage.value = result.created
            ? 'Added. Watch your inbox for confirmation.'
            : 'You are already on this attendee list.';
    } catch (submitError) {
        registrationError.value =
            submitError instanceof Error
                ? submitError.message
                : 'Unable to register interest.';
    } finally {
        registering.value = false;
    }
}

onMounted(() => loadCalendar());

onBeforeUnmount(() => dayEventsObserver?.disconnect());
</script>

<template>
    <Head title="Events Visual 2" />

    <div
        class="min-h-screen bg-slate-950 p-4 text-slate-50 md:p-8 lg:h-screen lg:overflow-hidden"
    >
        <section
            class="mx-auto grid max-w-7xl gap-6 lg:h-full lg:grid-cols-[360px_1fr]"
        >
            <aside class="space-y-5 lg:h-full lg:overflow-y-auto lg:pr-2">
                <div
                    class="rounded-3xl border border-white/10 bg-white/10 p-6 shadow-2xl backdrop-blur"
                >
                    <Badge
                        variant="outline"
                        class="border-cyan-300/40 bg-cyan-300/10 text-cyan-100"
                    >
                        Calendar view
                    </Badge>
                    <h1
                        class="mt-5 text-3xl font-semibold tracking-tight md:text-4xl"
                    >
                        Explore events by month.
                    </h1>
                    <p class="mt-3 text-sm text-slate-300">
                        A full-page calendar for scanning event volume by date,
                        filtered by location.
                    </p>
                </div>

                <div
                    class="rounded-3xl border border-white/10 bg-white/[0.04] p-5"
                >
                    <p class="text-sm text-slate-400">Calendar results</p>
                    <h2 class="mt-1 text-2xl font-semibold">
                        {{
                            loading
                                ? 'Loading events'
                                : `${total.toLocaleString()} matching events`
                        }}
                    </h2>
                    <p class="mt-2 text-sm text-slate-400">
                        {{ selectedLocationLabel }}
                    </p>
                </div>

                <form
                    class="space-y-4 rounded-3xl border border-white/10 bg-slate-900 p-5"
                    @submit.prevent="applyFilters"
                >
                    <div class="space-y-1.5">
                        <Label for="visual-two-search" class="text-slate-200"
                            >Event name</Label
                        >
                        <Input
                            id="visual-two-search"
                            v-model="filters.search"
                            type="search"
                            placeholder="Search event name"
                            class="bg-slate-950 text-slate-50"
                        />
                    </div>

                    <div class="space-y-1.5">
                        <Label for="visual-two-location" class="text-slate-200"
                            >Location</Label
                        >
                        <select
                            id="visual-two-location"
                            v-model="filters.location"
                            class="h-9 w-full rounded-md border border-white/15 bg-slate-950 px-3 text-sm text-slate-50"
                        >
                            <option value="">Anywhere</option>
                            <option
                                v-for="location in locations"
                                :key="location.slug"
                                :value="location.slug"
                            >
                                {{ location.label }}
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <Label
                                for="visual-two-status"
                                class="text-slate-200"
                                >Status</Label
                            >
                            <select
                                id="visual-two-status"
                                v-model="filters.status"
                                class="h-9 w-full rounded-md border border-white/15 bg-slate-950 px-3 text-sm text-slate-50"
                            >
                                <option value="">All</option>
                                <option
                                    v-for="status in statuses"
                                    :key="status"
                                    :value="status"
                                >
                                    {{ status }}
                                </option>
                            </select>
                        </div>
                        <div class="space-y-1.5">
                            <Label for="visual-two-type" class="text-slate-200"
                                >Type</Label
                            >
                            <select
                                id="visual-two-type"
                                v-model="filters.type"
                                class="h-9 w-full rounded-md border border-white/15 bg-slate-950 px-3 text-sm text-slate-50"
                            >
                                <option value="">All</option>
                                <option
                                    v-for="type in types"
                                    :key="type"
                                    :value="type"
                                >
                                    {{ type }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <Button
                        type="submit"
                        class="w-full bg-cyan-300 text-slate-950 hover:bg-cyan-200"
                    >
                        Update calendar
                    </Button>
                </form>

                <div
                    class="rounded-3xl border border-white/10 bg-slate-900 p-5"
                >
                    <p class="text-sm font-medium text-slate-200">
                        Busiest days
                    </p>
                    <div class="mt-4 space-y-3">
                        <div
                            v-for="day in busyDays"
                            :key="day.date"
                            class="flex items-center justify-between text-sm"
                        >
                            <span class="text-slate-300">
                                {{ formatCalendarDate(day.date) }}
                            </span>
                            <span
                                class="rounded-full bg-white/10 px-2 py-0.5 text-xs text-cyan-100"
                            >
                                {{ day.count.toLocaleString() }}
                            </span>
                        </div>
                        <p
                            v-if="busyDays.length === 0"
                            class="text-sm text-slate-500"
                        >
                            No events in this calendar range.
                        </p>
                    </div>
                </div>
            </aside>

            <main class="space-y-4 lg:h-full lg:overflow-y-auto lg:pr-3">
                <div
                    class="flex flex-wrap items-center justify-between gap-3 rounded-3xl border border-white/10 bg-slate-900 p-4"
                >
                    <Button
                        type="button"
                        variant="outline"
                        class="border-white/20 bg-transparent text-slate-50 hover:bg-white/10"
                        @click="goToMonth(previousMonth)"
                    >
                        Previous
                    </Button>
                    <div class="text-center">
                        <h2 class="text-3xl font-semibold">
                            {{ monthLabel || selectedMonth }}
                        </h2>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        class="border-white/20 bg-transparent text-slate-50 hover:bg-white/10"
                        @click="goToMonth(nextMonth)"
                    >
                        Next
                    </Button>
                </div>

                <p
                    v-if="error"
                    class="rounded-lg border border-red-400/40 bg-red-500/10 p-3 text-sm text-red-200"
                >
                    {{ error }}
                </p>

                <div
                    class="grid grid-cols-7 overflow-hidden rounded-3xl border border-white/10 bg-slate-900"
                >
                    <div
                        v-for="weekday in weekdays"
                        :key="weekday"
                        class="border-b border-white/10 bg-white/[0.04] p-3 text-center text-xs font-medium tracking-wide text-slate-400 uppercase"
                    >
                        {{ weekday }}
                    </div>

                    <div
                        v-for="day in days"
                        :key="day.date"
                        class="min-h-36 border-r border-b border-white/10 p-3 last:border-r-0"
                        :class="[
                            day.in_month
                                ? 'bg-slate-950'
                                : 'bg-slate-900/60 text-slate-500',
                            day.is_today
                                ? 'ring-1 ring-cyan-300 ring-inset'
                                : '',
                        ]"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span
                                class="flex size-8 items-center justify-center rounded-full text-sm font-semibold"
                                :class="
                                    day.is_today
                                        ? 'bg-cyan-300 text-slate-950'
                                        : 'bg-white/5 text-slate-200'
                                "
                            >
                                {{ day.day_number }}
                            </span>
                            <span
                                v-if="day.count > 0"
                                class="rounded-full bg-cyan-300/10 px-2 py-0.5 text-xs font-medium text-cyan-100"
                            >
                                {{ day.count.toLocaleString() }}
                            </span>
                        </div>

                        <div class="mt-3 space-y-2">
                            <button
                                v-for="event in day.events"
                                :key="event.id"
                                type="button"
                                class="w-full rounded-lg border border-white/10 bg-white/[0.04] p-2 text-left text-xs transition hover:border-cyan-300/40 hover:bg-cyan-300/10"
                                @click="openEventDetails(event)"
                            >
                                <span
                                    class="block truncate font-medium text-slate-100"
                                >
                                    {{ event.title }}
                                </span>
                                <span
                                    class="mt-1 block truncate text-slate-400"
                                >
                                    {{ event.location.label }} ·
                                    {{
                                        event.starts_at.time ??
                                        event.starts_at.display
                                    }}
                                </span>
                            </button>
                            <button
                                v-if="day.count > day.events.length"
                                type="button"
                                class="text-left text-xs font-medium text-cyan-100 hover:underline"
                                @click="openDayEvents(day)"
                            >
                                +{{
                                    (
                                        day.count - day.events.length
                                    ).toLocaleString()
                                }}
                                more
                            </button>
                        </div>
                    </div>
                </div>
            </main>
        </section>

        <Dialog v-model:open="dayEventsOpen">
            <DialogContent class="max-h-[85vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>Events on {{ selectedDayLabel }}</DialogTitle>
                </DialogHeader>

                <p
                    v-if="dayEventsError"
                    class="rounded-md bg-destructive/10 p-3 text-sm text-destructive"
                >
                    {{ dayEventsError }}
                </p>

                <div class="grid gap-3">
                    <button
                        v-for="event in dayEvents"
                        :key="event.id"
                        type="button"
                        class="grid gap-3 rounded-xl border p-3 text-left transition hover:border-primary/50 hover:bg-muted sm:grid-cols-[120px_1fr]"
                        @click="
                            dayEventsOpen = false;
                            openEventDetails(event);
                        "
                    >
                        <img
                            :src="event.images[0]"
                            :alt="event.title"
                            class="h-24 w-full rounded-lg object-cover"
                        />
                        <span class="space-y-2">
                            <span class="block text-base font-semibold">
                                {{ event.title }}
                            </span>
                            <span
                                class="line-clamp-2 block text-sm text-muted-foreground"
                            >
                                {{ event.description }}
                            </span>
                            <span
                                class="block text-xs font-medium text-muted-foreground"
                            >
                                {{ event.starts_at.display }} ·
                                {{ event.location.label }}
                            </span>
                        </span>
                    </button>

                    <div
                        ref="dayEventsSentinel"
                        class="h-8 w-full"
                        aria-hidden="true"
                    ></div>

                    <p
                        v-if="dayEventsLoading"
                        class="text-center text-sm text-muted-foreground"
                    >
                        Loading more events...
                    </p>
                    <p
                        v-else-if="
                            dayEventsLastPage !== null &&
                            dayEventsPage >= dayEventsLastPage
                        "
                        class="text-center text-sm text-muted-foreground"
                    >
                        No more events for this day.
                    </p>
                </div>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="selectedEvent !== null"
            @update:open="(open) => !open && (selectedEvent = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {{ selectedEvent?.title ?? 'Event details' }}
                    </DialogTitle>
                    <DialogDescription v-if="selectedEvent">
                        {{ selectedEvent.starts_at.display }} ·
                        {{ selectedEvent.location.label }}
                    </DialogDescription>
                </DialogHeader>

                <div
                    v-if="registrationMessage"
                    class="flex flex-col items-center gap-3 rounded-xl bg-primary/10 p-6 text-center"
                >
                    <span
                        class="flex size-12 items-center justify-center rounded-full bg-primary text-xl font-semibold text-primary-foreground"
                        aria-hidden="true"
                    >
                        ✓
                    </span>
                    <p class="text-base font-medium text-primary">
                        {{ registrationMessage }}
                    </p>
                </div>

                <div
                    v-else-if="selectedEvent && !showingAttendanceForm"
                    class="space-y-5"
                >
                    <div class="overflow-hidden rounded-xl border bg-muted">
                        <img
                            :src="selectedEvent.images[0]"
                            :alt="selectedEvent.title"
                            class="h-56 w-full object-cover"
                        />
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <Badge :variant="badgeVariant(selectedEvent.status)">
                            {{ selectedEvent.status }}
                        </Badge>
                        <Badge variant="outline">{{
                            selectedEvent.type
                        }}</Badge>
                    </div>

                    <p class="text-sm text-muted-foreground">
                        {{ selectedEvent.description }}
                    </p>

                    <div class="grid gap-3 text-sm">
                        <div class="flex justify-between gap-3">
                            <span class="text-muted-foreground">Venue</span>
                            <span class="text-right font-medium">
                                {{ selectedEvent.venue ?? 'Venue TBA' }}
                            </span>
                        </div>
                        <div class="flex justify-between gap-3">
                            <span class="text-muted-foreground">Location</span>
                            <span class="text-right font-medium">
                                {{ selectedEvent.location.label }}
                            </span>
                        </div>
                        <div class="flex justify-between gap-3">
                            <span class="text-muted-foreground">Time</span>
                            <span class="text-right font-medium">
                                {{ selectedEvent.starts_at.display }}
                            </span>
                        </div>
                        <div class="flex justify-between gap-3">
                            <span class="text-muted-foreground">Attendees</span>
                            <span class="text-right font-medium">
                                {{ selectedEvent.attendee_count }} interested
                            </span>
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" @click="showAttendanceForm">
                            Add me to the list
                        </Button>
                    </DialogFooter>
                </div>

                <form
                    v-else
                    class="space-y-4"
                    @submit.prevent="registerInterest"
                >
                    <div class="space-y-1.5">
                        <Label for="visual-two-name">Name</Label>
                        <Input
                            id="visual-two-name"
                            v-model="attendeeForm.name"
                            required
                            maxlength="120"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="visual-two-email">Email</Label>
                        <Input
                            id="visual-two-email"
                            v-model="attendeeForm.email"
                            type="email"
                            required
                            maxlength="255"
                        />
                    </div>
                    <p
                        v-if="registrationError"
                        class="rounded-md bg-destructive/10 p-3 text-sm text-destructive"
                    >
                        {{ registrationError }}
                    </p>
                    <DialogFooter>
                        <Button type="submit" :disabled="registering">
                            {{
                                registering ? 'Adding...' : 'Confirm attendance'
                            }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
