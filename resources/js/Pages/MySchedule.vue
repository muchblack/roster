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
const currentEmployeeId = computed(() => page.props.auth?.employee?.id);
const scheduleMonth = computed(() => props.month || new Date().toISOString().slice(0, 7));
const weekdays = ['日', '一', '二', '三', '四', '五', '六'];

const pad = (value) => String(value).padStart(2, '0');
const moveMonth = (offset) => {
    const [year, currentMonth] = scheduleMonth.value.split('-').map(Number);
    const date = new Date(year, currentMonth - 1 + offset, 1);

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}`;
};
const days = computed(() => {
    const [year, currentMonth] = scheduleMonth.value.split('-').map(Number);
    const first = new Date(year, currentMonth - 1, 1);
    const lastDate = new Date(year, currentMonth, 0).getDate();
    const blanks = Array.from({ length: first.getDay() }, (_, index) => ({ key: `blank-${index}` }));
    const dates = Array.from({ length: lastDate }, (_, index) => {
        const day = index + 1;

        return {
            key: `${scheduleMonth.value}-${pad(day)}`,
            day,
            date: `${scheduleMonth.value}-${pad(day)}`,
        };
    });

    return [...blanks, ...dates];
});
const shiftsByDateSlot = computed(() => props.shifts.reduce((groups, shift) => {
    const key = `${shift.date}-${shift.slot}`;
    groups[key] = groups[key] || [];
    groups[key].push(shift);

    return groups;
}, {}));
const shiftsFor = (date, slot) => shiftsByDateSlot.value[`${date}-${slot}`] || [];
const isOwnShift = (shift) => shift.employee_id === currentEmployeeId.value;
</script>

<template>
    <main class="min-h-screen bg-zinc-50 px-6 py-10 text-zinc-950">
        <section class="mx-auto max-w-6xl">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold">我的班表</h1>
                    <p class="mt-2 text-sm text-zinc-600">{{ scheduleMonth }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" :href="`/my-schedule?month=${moveMonth(-1)}`">上一月</a>
                    <a class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" :href="`/my-schedule?month=${moveMonth(1)}`">下一月</a>
                    <a
                        v-if="isManager"
                        class="rounded bg-zinc-950 px-4 py-2 text-sm font-medium text-white"
                        :href="`/schedules/${scheduleMonth}`"
                    >
                        前往班表管理
                    </a>
                </div>
            </div>

            <p v-if="message" class="mt-4 rounded border border-zinc-200 bg-white p-4 text-sm text-zinc-600">
                {{ message }}
            </p>

            <div class="mt-6 overflow-hidden rounded border border-zinc-200 bg-white">
                <div class="grid grid-cols-7 bg-zinc-100 text-center text-xs font-medium text-zinc-600">
                    <div v-for="weekday in weekdays" :key="weekday" class="px-2 py-3">{{ weekday }}</div>
                </div>
                <div class="grid grid-cols-7">
                    <div
                        v-for="day in days"
                        :key="day.key"
                        class="min-h-32 border-t border-zinc-100 p-2 text-sm [&:not(:nth-child(7n+1))]:border-l"
                    >
                        <template v-if="day.date">
                            <div class="font-medium">{{ day.day }}</div>
                            <div v-for="slot in ['morning', 'evening']" :key="slot" class="mt-3">
                                <div class="text-xs text-zinc-500">{{ slot === 'morning' ? '早班' : '晚班' }}</div>
                                <div class="mt-1 space-y-1">
                                    <div
                                        v-for="shift in shiftsFor(day.date, slot)"
                                        :key="shift.id"
                                        class="rounded border border-zinc-200 px-2 py-1 text-xs"
                                        :class="isOwnShift(shift) ? 'border-zinc-950 bg-zinc-950 font-medium text-white' : 'bg-zinc-50 text-zinc-700'"
                                    >
                                        {{ shift.employee_name }}
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </section>
    </main>
</template>
