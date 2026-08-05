<script setup>
import { router, useForm } from '@inertiajs/vue3';

defineProps({
    conflictPairs: {
        type: Array,
        required: true,
    },
    employees: {
        type: Array,
        required: true,
    },
});

const form = useForm({
    employee_a_id: '',
    employee_b_id: '',
});

const submit = () => form.post('/conflict-pairs', {
    preserveScroll: true,
    onSuccess: () => form.reset(),
});
const removePair = (pair) => router.delete(`/conflict-pairs/${pair.id}`, {
    preserveScroll: true,
    onSuccess: () => form.clearErrors(),
});
</script>

<template>
    <main class="min-h-screen bg-zinc-50 px-6 py-10 text-zinc-950">
        <section class="mx-auto max-w-5xl">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold">排班衝突設定</h1>
                    <p class="mt-2 text-sm text-zinc-600">避免指定員工出現在同一班次</p>
                </div>
                <a class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" href="/my-schedule">回我的班表</a>
            </div>

            <form class="mt-6 grid gap-4 rounded border border-zinc-200 bg-white p-4 md:grid-cols-3" @submit.prevent="submit">
                <div>
                    <label class="block text-sm font-medium" for="employee_a_id">員工 A</label>
                    <select
                        id="employee_a_id"
                        v-model="form.employee_a_id"
                        class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                    >
                        <option value="">選擇員工</option>
                        <option v-for="employee in employees" :key="employee.id" :value="employee.id">
                            {{ employee.name }}
                        </option>
                    </select>
                    <p v-if="form.errors.employee_a_id" class="mt-1 text-sm text-red-600">{{ form.errors.employee_a_id }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium" for="employee_b_id">員工 B</label>
                    <select
                        id="employee_b_id"
                        v-model="form.employee_b_id"
                        class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                    >
                        <option value="">選擇員工</option>
                        <option v-for="employee in employees" :key="employee.id" :value="employee.id">
                            {{ employee.name }}
                        </option>
                    </select>
                    <p v-if="form.errors.employee_b_id" class="mt-1 text-sm text-red-600">{{ form.errors.employee_b_id }}</p>
                </div>

                <div class="flex items-end">
                    <button
                        class="w-full rounded bg-zinc-950 px-4 py-2 text-sm font-medium text-white disabled:cursor-not-allowed disabled:bg-zinc-400"
                        type="submit"
                        :disabled="form.processing"
                    >
                        新增
                    </button>
                </div>
            </form>

            <div class="mt-6 overflow-hidden rounded border border-zinc-200 bg-white">
                <table class="w-full text-left text-sm">
                    <thead class="bg-zinc-100 text-zinc-600">
                        <tr>
                            <th class="px-4 py-3 font-medium">員工 A</th>
                            <th class="px-4 py-3 font-medium">員工 B</th>
                            <th class="px-4 py-3 font-medium">操作</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="pair in conflictPairs" :key="pair.id" class="border-t border-zinc-100">
                            <td class="px-4 py-3">{{ pair.employee_a_name }}</td>
                            <td class="px-4 py-3">{{ pair.employee_b_name }}</td>
                            <td class="px-4 py-3">
                                <button class="text-sm text-red-600" type="button" @click="removePair(pair)">刪除</button>
                            </td>
                        </tr>
                        <tr v-if="conflictPairs.length === 0">
                            <td class="px-4 py-6 text-zinc-500" colspan="3">目前沒有排班衝突設定</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
