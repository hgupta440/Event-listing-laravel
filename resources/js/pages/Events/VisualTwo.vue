<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
    submitAttendance,
    useEventVisualBrowser,
} from './visual';
import type {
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

const browser = useEventVisualBrowser('/events-visual-2/data', props.filters);
const selectedEvent = ref<EventVisualItem | null>(null);
const registering = ref(false);
const registrationMessage = ref('');
const registrationError = ref('');
const sentinel = ref<HTMLElement | null>(null);
let observer: IntersectionObserver | null = null;
const attendeeForm = reactive({
    name: '',
    email: '',
});

const groupedEvents = computed(() => {
    const groups = new Map<string, EventVisualItem[]>();

    for (const event of browser.rows.value) {
        const key = event.starts_at.date ?? 'Date TBA';
        groups.set(key, [...(groups.get(key) ?? []), event]);
    }

    return [...groups.entries()].map(([date, events]) => ({ date, events }));
});

const visibleLocations = computed(() => {
    const counts = new Map<string, { label: string; count: number }>();

    for (const event of browser.rows.value) {
        const current = counts.get(event.location.label) ?? {
            label: event.location.label,
            count: 0,
        };
        current.count += 1;
        counts.set(event.location.label, current);
    }

    return [...counts.values()].sort((a, b) => b.count - a.count).slice(0, 8);
});

function openRegistration(event: EventVisualItem) {
    selectedEvent.value = event;
    attendeeForm.name = '';
    attendeeForm.email = '';
    registrationMessage.value = '';
    registrationError.value = '';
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
            browser.incrementAttendeeCount(selectedEvent.value.id);
        }

        registrationMessage.value = result.created
            ? 'Added. Watch your inbox for confirmation.'
            : 'You are already on this attendee list.';
    } catch (error) {
        registrationError.value =
            error instanceof Error
                ? error.message
                : 'Unable to register interest.';
    } finally {
        registering.value = false;
    }
}

onMounted(() => {
    observer = new IntersectionObserver(
        (entries) => {
            if (entries[0]?.isIntersecting) {
                browser.loadMore();
            }
        },
        { rootMargin: '700px' },
    );

    if (sentinel.value) {
        observer.observe(sentinel.value);
    }

    browser.loadMore();
});

onBeforeUnmount(() => observer?.disconnect());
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
                        >Timeline view</Badge
                    >
                    <h1
                        class="mt-5 text-3xl font-semibold tracking-tight md:text-4xl"
                    >
                        Plan by time, then choose the city.
                    </h1>
                    <p class="mt-3 text-sm text-slate-300">
                        A compact agenda layout for scanning upcoming events
                        across global timezones.
                    </p>
                </div>

                <div
                    class="rounded-3xl border border-white/10 bg-white/[0.04] p-5"
                >
                    <p class="text-sm text-slate-400">Agenda results</p>
                    <h2 class="mt-1 text-2xl font-semibold">
                        {{
                            browser.total.value === null
                                ? 'Loading events'
                                : `${browser.total.value.toLocaleString()} matching events`
                        }}
                    </h2>
                </div>

                <form
                    class="space-y-4 rounded-3xl border border-white/10 bg-slate-900 p-5"
                    @submit.prevent="browser.applyFilters"
                >
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-1.5">
                            <Label for="visual-two-from" class="text-slate-200"
                                >From</Label
                            >
                            <Input
                                id="visual-two-from"
                                v-model="browser.filters.from"
                                type="date"
                                class="bg-slate-950 text-slate-50"
                            />
                        </div>
                        <div class="space-y-1.5">
                            <Label for="visual-two-to" class="text-slate-200"
                                >To</Label
                            >
                            <Input
                                id="visual-two-to"
                                v-model="browser.filters.to"
                                type="date"
                                class="bg-slate-950 text-slate-50"
                            />
                        </div>
                    </div>

                    <div class="space-y-1.5">
                        <Label for="visual-two-location" class="text-slate-200"
                            >Location</Label
                        >
                        <select
                            id="visual-two-location"
                            v-model="browser.filters.location"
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
                                v-model="browser.filters.status"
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
                                v-model="browser.filters.type"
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
                        >Refresh agenda</Button
                    >
                </form>

                <div
                    class="rounded-3xl border border-white/10 bg-slate-900 p-5"
                >
                    <p class="text-sm font-medium text-slate-200">
                        Active locations
                    </p>
                    <div class="mt-4 space-y-3">
                        <div
                            v-for="location in visibleLocations"
                            :key="location.label"
                            class="flex items-center justify-between text-sm"
                        >
                            <span class="text-slate-300">{{
                                location.label
                            }}</span>
                            <span
                                class="rounded-full bg-white/10 px-2 py-0.5 text-xs text-cyan-100"
                                >{{ location.count }}</span
                            >
                        </div>
                        <p
                            v-if="visibleLocations.length === 0"
                            class="text-sm text-slate-500"
                        >
                            Load events to see city clusters.
                        </p>
                    </div>
                </div>
            </aside>

            <main class="space-y-6 lg:h-full lg:overflow-y-auto lg:pr-3">
                <p
                    v-if="browser.error.value"
                    class="rounded-lg border border-red-400/40 bg-red-500/10 p-3 text-sm text-red-200"
                >
                    {{ browser.error.value }}
                </p>

                <div class="space-y-8">
                    <section
                        v-for="group in groupedEvents"
                        :key="group.date"
                        class="relative"
                    >
                        <div
                            class="sticky top-0 z-10 mb-4 border-b border-white/10 bg-slate-950/95 py-3 backdrop-blur"
                        >
                            <h3 class="text-lg font-semibold text-cyan-100">
                                All Events
                            </h3>
                        </div>

                        <div class="relative space-y-4">
                            
                            <Card
                                v-for="event in group.events"
                                :key="event.id"
                                class="relative  overflow-hidden border-white/10 bg-slate-900 py-0 text-slate-50 shadow-xl transition duration-300 hover:translate-x-1 hover:border-cyan-300/40"
                            >
                                <span
                                    class="absolute top-6 -left-[1.55rem] h-3 w-3 rounded-full bg-cyan-300 shadow-[0_0_20px_rgba(103,232,249,0.9)]"
                                ></span>
                                <CardContent
                                    class="grid gap-0 p-0 md:grid-cols-[220px_1fr]"
                                >
                                    <img
                                        :src="event.images[0]"
                                        :alt="event.title"
                                        class="h-52 w-full object-cover md:h-full"
                                        loading="lazy"
                                    />
                                    <div class="space-y-4 p-5">
                                        <div class="flex flex-wrap gap-2">
                                            <Badge
                                                :variant="
                                                    badgeVariant(event.status)
                                                "
                                                >{{ event.status }}</Badge
                                            >
                                            <Badge
                                                variant="outline"
                                                class="border-white/20 text-slate-100"
                                                >{{ event.type }}</Badge
                                            >
                                        </div>

                                        <div class="space-y-2">
                                            <h4 class="text-2xl font-semibold">
                                                {{ event.title }}
                                            </h4>
                                            <p
                                                class="line-clamp-2 text-sm text-slate-300"
                                            >
                                                {{ event.description }}
                                            </p>
                                        </div>

                                        <div
                                            class="grid gap-3 text-sm md:grid-cols-3"
                                        >
                                            <div>
                                                <p class="text-slate-500">
                                                    Local time
                                                </p>
                                                <p
                                                    class="font-medium text-slate-100"
                                                >
                                                    {{
                                                        event.starts_at.time ??
                                                        event.starts_at.display
                                                    }}
                                                </p>
                                            </div>
                                            <div>
                                                <p class="text-slate-500">
                                                    Location
                                                </p>
                                                <p
                                                    class="font-medium text-slate-100"
                                                >
                                                    {{ event.location.label }}
                                                </p>
                                            </div>
                                            <div>
                                                <p class="text-slate-500">
                                                    Attendees
                                                </p>
                                                <p
                                                    class="font-medium text-slate-100"
                                                >
                                                    {{ event.attendee_count }}
                                                    interested
                                                </p>
                                            </div>
                                        </div>

                                        <div
                                            class="flex flex-wrap items-center justify-between gap-3"
                                        >
                                            <p class="text-xs text-slate-500">
                                                {{ event.venue ?? 'Venue TBA' }}
                                            </p>
                                            <Button
                                                type="button"
                                                class="bg-cyan-300 text-slate-950 hover:bg-cyan-200"
                                                @click="openRegistration(event)"
                                            >
                                                Attend
                                            </Button>
                                        </div>
                                    </div>
                                </CardContent>
                            </Card>
                        </div>
                    </section>
                </div>

                <div class="flex justify-center py-6">
                    <div
                        ref="sentinel"
                        class="h-8 w-full"
                        aria-hidden="true"
                    ></div>
                    <p
                        v-if="browser.loading.value"
                        class="text-sm text-slate-500"
                    >
                        Loading more agenda items...
                    </p>
                    <p
                        v-else-if="
                            browser.hasLoadedOnce.value &&
                            !browser.hasMore.value
                        "
                        class="text-sm text-slate-500"
                    >
                        No more agenda items for this filter.
                    </p>
                </div>
            </main>
        </section>

        <Dialog
            :open="selectedEvent !== null"
            @update:open="(open) => !open && (selectedEvent = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Attend this event</DialogTitle>
                    <DialogDescription v-if="selectedEvent">
                        Add yourself to {{ selectedEvent.title }} and receive a
                        confirmation email.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-4" @submit.prevent="registerInterest">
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
                        v-if="registrationMessage"
                        class="rounded-md bg-primary/10 p-3 text-sm text-primary"
                    >
                        {{ registrationMessage }}
                    </p>
                    <p
                        v-if="registrationError"
                        class="rounded-md bg-destructive/10 p-3 text-sm text-destructive"
                    >
                        {{ registrationError }}
                    </p>
                    <DialogFooter>
                        <Button type="submit" :disabled="registering">{{
                            registering ? 'Adding...' : 'Confirm attendance'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
