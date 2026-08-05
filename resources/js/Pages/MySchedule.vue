<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({
    message: {
        type: String,
        default: null,
    },
    month: {
        type: String,
        default: '',
    },
    shifts: {
        type: Array,
        default: () => [],
    },
});

const page = usePage();
const isManager = computed(() => page.props.auth?.employee?.employee_type === 'manager');
const scheduleMonth = computed(() => props.month || new Date().toISOString().slice(0, 7));
</script>

<template>
    <main class="min-h-screen bg-zinc-50 px-6 py-10 text-zinc-950">
        <section class="mx-auto max-w-3xl">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold">我的班表</h1>
                    <p class="mt-2 text-sm text-zinc-600">{{ month }}</p>
                </div>
                <a
                    v-if="isManager"
                    class="rounded bg-zinc-950 px-4 py-2 text-sm font-medium text-white"
                    :href="`/schedules/${scheduleMonth}`"
                >
                    前往班表管理
                </a>
            </div>
            <p v-if="message" class="mt-4 rounded border border-zinc-200 bg-white p-4 text-sm text-zinc-600">
                {{ message }}
            </p>
            <ul v-else class="mt-4 divide-y divide-zinc-100 rounded border border-zinc-200 bg-white">
                <li v-for="shift in shifts" :key="shift.id" class="flex items-center justify-between px-4 py-3 text-sm">
                    <span>{{ shift.date }}</span>
                    <span class="text-zinc-600">{{ shift.slot }}</span>
                </li>
            </ul>
        </section>
    </main>
</template>
