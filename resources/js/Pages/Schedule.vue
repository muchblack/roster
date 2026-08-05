<script setup>
import { computed } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import { useMonthCalendar, weekdays } from '../composables/useMonthCalendar';

const props = defineProps({
    schedule: {
        type: Object,
        required: true,
    },
    employees: {
        type: Array,
        required: true,
    },
    shifts: {
        type: Array,
        required: true,
    },
});

const page = usePage();
const month = computed(() => props.schedule.month.slice(0, 7));
const warnings = computed(() => page.props.flash?.warning || []);
const autoSummary = computed(() => page.props.flash?.auto_schedule_summary);
const isPublished = computed(() => props.schedule.status === 'published');
const shiftsProp = computed(() => props.shifts);
const { days, shiftsFor } = useMonthCalendar(month, shiftsProp);
const employeeShiftCounts = computed(() => {
    const counts = {};
    props.shifts.forEach((shift) => {
        counts[shift.employee_id] = (counts[shift.employee_id] || 0) + 1;
    });

    return props.employees.map((employee) => ({
        id: employee.id,
        name: employee.name,
        count: counts[employee.id] || 0,
    }));
});

const form = useForm({
    date: `${month.value}-01`,
    slot: 'morning',
    employee_id: '',
});
const autoForm = useForm({
    minimum_headcount: 1,
    minimum_headcount_weight: 70,
    fair_distribution_weight: 30,
    minimum_monthly_shifts: 0,
    minimum_shifts_weight: 0,
});

const pad = (value) => String(value).padStart(2, '0');
const moveMonth = (offset) => {
    const [year, currentMonth] = month.value.split('-').map(Number);
    const date = new Date(year, currentMonth - 1 + offset, 1);

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}`;
};
const lastDay = computed(() => {
    const [year, currentMonth] = month.value.split('-').map(Number);

    return `${month.value}-${pad(new Date(year, currentMonth, 0).getDate())}`;
});
const slotLabel = (slot) => (slot === 'morning' ? '早班' : '晚班');
const submit = () => form.post(`/schedules/${month.value}/shifts`, {
    preserveScroll: true,
    onSuccess: () => form.reset('employee_id'),
});
const suggest = () => autoForm.post(`/schedules/${month.value}/auto-suggest`, { preserveScroll: true });
const removeShift = (shift) => router.delete(`/schedules/${month.value}/shifts/${shift.id}`, { preserveScroll: true });
const publish = () => router.post(`/schedules/${month.value}/publish`, {}, { preserveScroll: true });
const clearMonthShifts = () => {
    if (!window.confirm('即將清除整個月份的所有班次，此動作無法復原，確定要繼續嗎？')) {
        return;
    }

    router.delete(`/schedules/${month.value}/shifts`, { preserveScroll: true });
};
</script>

<template>
    <main class="min-h-screen bg-zinc-50 px-6 py-10 text-zinc-950">
        <section class="mx-auto max-w-5xl">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold">班表管理</h1>
                    <p class="mt-2 text-sm text-zinc-600">{{ month }} · {{ schedule.status }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" href="/my-schedule">回我的班表</a>
                    <a class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" href="/day-offs/ad-hoc">待審核</a>
                    <a class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" href="/conflict-pairs">排班衝突設定</a>
                    <a class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" href="/employees">員工管理</a>
                    <a class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" :href="`/schedules/${moveMonth(-1)}`">上一月</a>
                    <a class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" :href="`/schedules/${moveMonth(1)}`">下一月</a>
                    <a
                        v-if="isPublished"
                        class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm"
                        :href="`/schedules/${month}/export`"
                    >
                        匯出 CSV
                    </a>
                    <button
                        v-if="!isPublished"
                        class="rounded border border-red-200 bg-white px-3 py-2 text-sm font-medium text-red-600"
                        type="button"
                        @click="clearMonthShifts"
                    >
                        清除本月班次
                    </button>
                    <button
                        v-if="!isPublished"
                        class="rounded bg-zinc-950 px-3 py-2 text-sm font-medium text-white"
                        type="button"
                        @click="publish"
                    >
                        發布
                    </button>
                    <span v-else class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm text-zinc-600">已發布</span>
                </div>
            </div>

            <form class="mt-6 grid gap-4 rounded border border-zinc-200 bg-white p-4 md:grid-cols-4" @submit.prevent="submit">
                <div>
                    <label class="block text-sm font-medium" for="date">日期</label>
                    <input
                        id="date"
                        v-model="form.date"
                        class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                        type="date"
                        :min="`${month}-01`"
                        :max="lastDay"
                    >
                    <p v-if="form.errors.date" class="mt-1 text-sm text-red-600">{{ form.errors.date }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium" for="slot">班次</label>
                    <select
                        id="slot"
                        v-model="form.slot"
                        class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                    >
                        <option value="morning">早班（4 小時）</option>
                        <option value="evening">晚班（4 小時）</option>
                    </select>
                    <p v-if="form.errors.slot" class="mt-1 text-sm text-red-600">{{ form.errors.slot }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium" for="employee_id">員工</label>
                    <select
                        id="employee_id"
                        v-model="form.employee_id"
                        class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                    >
                        <option value="">選擇員工</option>
                        <option v-for="employee in employees" :key="employee.id" :value="employee.id">
                            {{ employee.name }}
                        </option>
                    </select>
                    <p v-if="form.errors.employee_id" class="mt-1 text-sm text-red-600">{{ form.errors.employee_id }}</p>
                </div>

                <div class="flex items-end">
                    <button
                        class="w-full rounded bg-zinc-950 px-4 py-2 text-sm font-medium text-white disabled:cursor-not-allowed disabled:bg-zinc-400"
                        type="submit"
                        :disabled="form.processing"
                    >
                        指派
                    </button>
                </div>
            </form>

            <ul v-if="warnings.length" class="mt-4 rounded border border-zinc-200 bg-white p-4 text-sm text-zinc-700">
                <li v-for="warning in warnings" :key="warning">{{ warning }}</li>
            </ul>

            <section class="mt-6 rounded border border-zinc-200 bg-white p-4">
                <h2 class="text-lg font-semibold">自動排班建議</h2>
                <form class="mt-4 grid gap-4 md:grid-cols-6" @submit.prevent="suggest">
                    <div>
                        <label class="block text-sm font-medium" for="minimum_headcount">最低出勤人數</label>
                        <input
                            id="minimum_headcount"
                            v-model="autoForm.minimum_headcount"
                            class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                            type="number"
                            min="1"
                            max="20"
                        >
                        <p v-if="autoForm.errors.minimum_headcount" class="mt-1 text-sm text-red-600">{{ autoForm.errors.minimum_headcount }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium" for="minimum_headcount_weight">出勤權重</label>
                        <input
                            id="minimum_headcount_weight"
                            v-model="autoForm.minimum_headcount_weight"
                            class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                            type="number"
                            min="0"
                            max="100"
                        >
                        <p v-if="autoForm.errors.minimum_headcount_weight" class="mt-1 text-sm text-red-600">{{ autoForm.errors.minimum_headcount_weight }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium" for="fair_distribution_weight">平均分配權重</label>
                        <input
                            id="fair_distribution_weight"
                            v-model="autoForm.fair_distribution_weight"
                            class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                            type="number"
                            min="0"
                            max="100"
                        >
                        <p v-if="autoForm.errors.fair_distribution_weight" class="mt-1 text-sm text-red-600">{{ autoForm.errors.fair_distribution_weight }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium" for="minimum_monthly_shifts">最低工作班次</label>
                        <input
                            id="minimum_monthly_shifts"
                            v-model="autoForm.minimum_monthly_shifts"
                            class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                            type="number"
                            min="0"
                            max="62"
                        >
                        <p class="mt-1 text-xs text-zinc-500">每班 4 小時</p>
                        <p v-if="autoForm.errors.minimum_monthly_shifts" class="mt-1 text-sm text-red-600">{{ autoForm.errors.minimum_monthly_shifts }}</p>
                    </div>

                    <div>
                        <label class="block text-sm font-medium" for="minimum_shifts_weight">最低工作班次權重</label>
                        <input
                            id="minimum_shifts_weight"
                            v-model="autoForm.minimum_shifts_weight"
                            class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                            type="number"
                            min="0"
                            max="100"
                        >
                        <p v-if="autoForm.errors.minimum_shifts_weight" class="mt-1 text-sm text-red-600">{{ autoForm.errors.minimum_shifts_weight }}</p>
                    </div>

                    <div class="flex items-end">
                        <button
                            class="w-full rounded bg-zinc-950 px-4 py-2 text-sm font-medium text-white disabled:cursor-not-allowed disabled:bg-zinc-400"
                            type="submit"
                            :disabled="autoForm.processing"
                        >
                            產生建議
                        </button>
                    </div>
                </form>

                <p v-if="autoForm.errors.weights" class="mt-3 text-sm text-red-600">{{ autoForm.errors.weights }}</p>
                <p v-if="autoForm.errors.schedule" class="mt-3 text-sm text-red-600">{{ autoForm.errors.schedule }}</p>

                <div v-if="autoSummary" class="mt-4 rounded border border-zinc-200 p-4 text-sm">
                    <p class="font-medium">新增 {{ autoSummary.created_shift_count }} 筆班次</p>
                    <ul v-if="autoSummary.shortfalls.length" class="mt-3 divide-y divide-zinc-100">
                        <li v-for="shortfall in autoSummary.shortfalls" :key="`${shortfall.date}-${shortfall.slot}`" class="py-2">
                            {{ shortfall.date }} {{ slotLabel(shortfall.slot) }}：{{ shortfall.assigned }} / {{ shortfall.minimum_headcount }}
                        </li>
                    </ul>
                    <p v-else class="mt-2 text-zinc-600">沒有缺額。</p>
                </div>
            </section>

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
                                <div class="text-xs text-zinc-500">{{ slotLabel(slot) }}</div>
                                <div class="mt-1 space-y-1">
                                    <div
                                        v-for="shift in shiftsFor(day.date, slot)"
                                        :key="shift.id"
                                        class="flex items-center justify-between gap-1 rounded border border-zinc-200 bg-zinc-50 px-2 py-1 text-xs text-zinc-700"
                                    >
                                        <span>{{ shift.employee_name }}</span>
                                        <button class="text-red-600" type="button" @click="removeShift(shift)">移除</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <div class="mt-6 overflow-hidden rounded border border-zinc-200 bg-white">
                <div class="border-b border-zinc-100 px-4 py-3">
                    <h2 class="font-semibold">本月排班統計</h2>
                </div>
                <table class="w-full text-left text-sm">
                    <thead class="bg-zinc-100 text-zinc-600">
                        <tr>
                            <th class="px-4 py-3 font-medium">員工</th>
                            <th class="px-4 py-3 font-medium">總班次</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="employee in employeeShiftCounts" :key="employee.id" class="border-t border-zinc-100">
                            <td class="px-4 py-3">{{ employee.name }}</td>
                            <td class="px-4 py-3">{{ employee.count }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
