<script setup>
import { router } from '@inertiajs/vue3';

defineProps({
    adHocDayOffRequests: {
        type: Array,
        required: true,
    },
    shiftSwapRequests: {
        type: Array,
        required: true,
    },
});

const slotLabel = (slot) => (slot === 'morning' ? '早班' : '晚班');
const modeLabel = (mode) => (mode === 'swap' ? '交換班次' : '改派班次');
const reviewDayOff = (request, status) => router.post(`/day-offs/ad-hoc/${request.id}/${status}`, {}, { preserveScroll: true });
const reviewSwap = (request, status) => router.post(`/shift-swaps/${request.id}/${status}`, {}, { preserveScroll: true });
</script>

<template>
    <main class="min-h-screen bg-zinc-50 px-6 py-10 text-zinc-950">
        <section class="mx-auto max-w-5xl">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold">待審核</h1>
                    <p class="mt-2 text-sm text-zinc-600">臨時請假與調班申請</p>
                </div>
                <a class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" href="/my-schedule">回我的班表</a>
            </div>

            <section class="mt-6 rounded border border-zinc-200 bg-white">
                <div class="border-b border-zinc-100 px-4 py-3">
                    <h2 class="font-semibold">臨時請假待審核</h2>
                </div>
                <p v-if="adHocDayOffRequests.length === 0" class="px-4 py-6 text-sm text-zinc-500">目前沒有待審核項目</p>
                <ul v-else class="divide-y divide-zinc-100">
                    <li v-for="request in adHocDayOffRequests" :key="request.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                        <div>
                            <p class="font-medium">{{ request.employee_name }}</p>
                            <p class="mt-1 text-zinc-600">{{ request.date }}</p>
                        </div>
                        <div class="flex gap-2">
                            <button class="rounded bg-zinc-950 px-3 py-2 text-sm font-medium text-white" type="button" @click="reviewDayOff(request, 'approve')">核准</button>
                            <button class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" type="button" @click="reviewDayOff(request, 'reject')">拒絕</button>
                        </div>
                    </li>
                </ul>
            </section>

            <section class="mt-6 rounded border border-zinc-200 bg-white">
                <div class="border-b border-zinc-100 px-4 py-3">
                    <h2 class="font-semibold">調班待審核</h2>
                </div>
                <p v-if="shiftSwapRequests.length === 0" class="px-4 py-6 text-sm text-zinc-500">目前沒有待審核項目</p>
                <ul v-else class="divide-y divide-zinc-100">
                    <li v-for="request in shiftSwapRequests" :key="request.id" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 text-sm">
                        <div>
                            <p class="font-medium">{{ request.requesting_employee_name }} · {{ modeLabel(request.mode) }}</p>
                            <p class="mt-1 text-zinc-600">
                                {{ request.source.date }} {{ slotLabel(request.source.slot) }}
                                →
                                {{ request.target.date }} {{ slotLabel(request.target.slot) }}
                            </p>
                        </div>
                        <div class="flex gap-2">
                            <button class="rounded bg-zinc-950 px-3 py-2 text-sm font-medium text-white" type="button" @click="reviewSwap(request, 'approve')">核准</button>
                            <button class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" type="button" @click="reviewSwap(request, 'reject')">拒絕</button>
                        </div>
                    </li>
                </ul>
            </section>
        </section>
    </main>
</template>
