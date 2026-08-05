<script setup>
defineProps({
    schedule: {
        type: Object,
        required: true,
    },
    shifts: {
        type: Array,
        required: true,
    },
});
</script>

<template>
    <main class="min-h-screen bg-zinc-50 px-6 py-10 text-zinc-950">
        <section class="mx-auto max-w-5xl">
            <h1 class="text-2xl font-semibold">班表管理</h1>
            <p class="mt-2 text-sm text-zinc-600">{{ schedule.month }} · {{ schedule.status }}</p>

            <div class="mt-6 overflow-hidden rounded border border-zinc-200 bg-white">
                <table class="w-full text-left text-sm">
                    <thead class="bg-zinc-100 text-zinc-600">
                        <tr>
                            <th class="px-4 py-3 font-medium">日期</th>
                            <th class="px-4 py-3 font-medium">班次</th>
                            <th class="px-4 py-3 font-medium">員工</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="shift in shifts" :key="shift.id" class="border-t border-zinc-100">
                            <td class="px-4 py-3">{{ shift.date }}</td>
                            <td class="px-4 py-3">{{ shift.slot }}</td>
                            <td class="px-4 py-3">{{ shift.employee_name }}</td>
                        </tr>
                        <tr v-if="shifts.length === 0">
                            <td class="px-4 py-6 text-zinc-500" colspan="3">尚無班次</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
