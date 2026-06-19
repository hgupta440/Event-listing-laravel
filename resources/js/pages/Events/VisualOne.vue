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

const browser = useEventVisualBrowser(props.filters);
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

const totalLabel = computed(() => {
    if (browser.total.value === null) {
        return 'Curated events loading';
    }

    return `${browser.total.value.toLocaleString()} events found`;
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
            ? 'You are on the list. Confirmation email sent.'
            : 'You were already on the list. We refreshed your name.';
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
    <Head title="Events Visual 1" />

    <div
        class="min-h-screen bg-gradient-to-b from-background via-muted/20 to-background p-4 md:p-8"
    >
        <section class="mx-auto flex max-w-7xl flex-col gap-6">
            <div class="sticky top-4 z-20">
                <div
                    class="overflow-hidden rounded-3xl border bg-card shadow-sm"
                >
                    <div
                        class="grid gap-6 p-6 md:grid-cols-[1.25fr_0.75fr] md:p-8"
                    >
                        <div class="flex flex-col justify-between gap-8">
                            <div class="space-y-4">
                                <Badge variant="secondary" class="w-fit"
                                    >Card discovery</Badge
                                >
                                <div class="space-y-3">
                                    <h1
                                        class="max-w-3xl text-4xl font-semibold tracking-tight md:text-6xl"
                                    >
                                        Browse standout events around the world.
                                    </h1>
                                    <p
                                        class="max-w-2xl text-base text-muted-foreground md:text-lg"
                                    >
                                        A visual grid for concerts, festivals,
                                        workshops, and meetups with local time
                                        and approximate city labels.
                                    </p>
                                </div>
                            </div>
                            <p
                                class="text-sm font-medium text-muted-foreground"
                            >
                                {{ totalLabel }}
                            </p>
                        </div>

                        <form
                            class="grid content-end gap-3 rounded-2xl bg-muted/50 p-4"
                            @submit.prevent="browser.applyFilters"
                        >
                            <div class="space-y-1.5">
                                <Label for="visual-one-search"
                                    >Event name</Label
                                >
                                <Input
                                    id="visual-one-search"
                                    v-model="browser.filters.search"
                                    type="search"
                                    placeholder="Search event name"
                                />
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div class="space-y-1.5">
                                    <Label for="visual-one-from">From</Label>
                                    <Input
                                        id="visual-one-from"
                                        v-model="browser.filters.from"
                                        type="date"
                                    />
                                </div>
                                <div class="space-y-1.5">
                                    <Label for="visual-one-to">To</Label>
                                    <Input
                                        id="visual-one-to"
                                        v-model="browser.filters.to"
                                        type="date"
                                    />
                                </div>
                            </div>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div class="space-y-1.5">
                                    <Label for="visual-one-location"
                                        >Location</Label
                                    >
                                    <select
                                        id="visual-one-location"
                                        v-model="browser.filters.location"
                                        class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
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
                                <div class="space-y-1.5">
                                    <Label for="visual-one-type">Type</Label>
                                    <select
                                        id="visual-one-type"
                                        v-model="browser.filters.type"
                                        class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm"
                                    >
                                        <option value="">All types</option>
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
                            <Button type="submit">Explore events</Button>
                        </form>
                    </div>
                </div>
            </div>

            <p
                v-if="browser.error.value"
                class="rounded-lg border border-destructive/30 bg-destructive/10 p-3 text-sm text-destructive"
            >
                {{ browser.error.value }}
            </p>

            <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                <Card
                    v-for="(event, index) in browser.rows.value"
                    :key="event.id"
                    class="group overflow-hidden py-0 transition duration-300 hover:-translate-y-1 hover:shadow-xl"
                    :style="{
                        animationDelay: `${Math.min(index, 12) * 35}ms`,
                    }"
                >
                    <div class="relative aspect-[4/3] overflow-hidden bg-muted">
                        <img
                            :src="event.images[0]"
                            :alt="event.title"
                            class="h-full w-full object-cover transition duration-500 group-hover:scale-105"
                            loading="lazy"
                        />
                        <img
                            v-if="event.images[1]"
                            :src="event.images[1]"
                            :alt="`${event.title} alternate`"
                            class="absolute right-3 bottom-3 h-20 w-28 rounded-xl border-2 border-background object-cover shadow-lg transition duration-300 group-hover:rotate-2"
                            loading="lazy"
                        />
                        <div class="absolute top-3 left-3 flex gap-2">
                            <Badge :variant="badgeVariant(event.status)">{{
                                event.status
                            }}</Badge>
                            <Badge variant="outline" class="bg-background/80">{{
                                event.type
                            }}</Badge>
                        </div>
                    </div>

                    <CardContent class="flex flex-1 flex-col gap-5 p-5">
                        <div class="space-y-2">
                            <div class="flex items-start justify-between gap-3">
                                <h2 class="line-clamp-2 text-xl font-semibold">
                                    {{ event.title }}
                                </h2>
                                <span
                                    class="shrink-0 rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary"
                                >
                                    {{ event.attendee_count }} going
                                </span>
                            </div>
                            <p
                                class="line-clamp-3 text-sm text-muted-foreground"
                            >
                                {{ event.description }}
                            </p>
                        </div>

                        <div class="grid gap-2 text-sm">
                            <div class="flex justify-between gap-3">
                                <span class="text-muted-foreground">Where</span>
                                <span class="text-right font-medium">{{
                                    event.venue ?? event.location.label
                                }}</span>
                            </div>
                            <div class="flex justify-between gap-3">
                                <span class="text-muted-foreground">City</span>
                                <span class="text-right font-medium">{{
                                    event.location.label
                                }}</span>
                            </div>
                            <div class="flex justify-between gap-3">
                                <span class="text-muted-foreground">When</span>
                                <span class="text-right font-medium">{{
                                    event.starts_at.display
                                }}</span>
                            </div>
                        </div>

                        <Button
                            class="mt-auto"
                            type="button"
                            @click="openRegistration(event)"
                            >Register interest</Button
                        >
                    </CardContent>
                </Card>
            </div>

            <div class="flex justify-center py-6">
                <div ref="sentinel" class="h-8 w-full" aria-hidden="true"></div>
                <p
                    v-if="browser.loading.value"
                    class="text-sm text-muted-foreground"
                >
                    Loading more events...
                </p>
                <p
                    v-else-if="
                        browser.hasLoadedOnce.value && !browser.hasMore.value
                    "
                    class="text-sm text-muted-foreground"
                >
                    You reached the end of this result set.
                </p>
            </div>
        </section>

        <Dialog
            :open="selectedEvent !== null"
            @update:open="(open) => !open && (selectedEvent = null)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Register interest</DialogTitle>
                    <DialogDescription v-if="selectedEvent">
                        Join the attendee list for {{ selectedEvent.title }}.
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

                <form
                    v-else
                    class="space-y-4"
                    @submit.prevent="registerInterest"
                >
                    <div class="space-y-1.5">
                        <Label for="visual-one-name">Name</Label>
                        <Input
                            id="visual-one-name"
                            v-model="attendeeForm.name"
                            required
                            maxlength="120"
                        />
                    </div>
                    <div class="space-y-1.5">
                        <Label for="visual-one-email">Email</Label>
                        <Input
                            id="visual-one-email"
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
                        <Button type="submit" :disabled="registering">{{
                            registering ? 'Adding...' : 'Add me to the list'
                        }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
