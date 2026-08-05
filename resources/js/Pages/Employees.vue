<script setup>
import { useForm } from '@inertiajs/vue3';

defineProps({
    employees: {
        type: Array,
        required: true,
    },
});

const form = useForm({
    name: '',
    email: '',
    password: '',
    employee_type: 'part_time',
});

const typeLabel = (type) => ({
    manager: '管理職',
    full_time: '正職',
    part_time: '兼職',
}[type] || type);

const submit = () => form.post('/employees', {
    preserveScroll: true,
    onSuccess: () => form.reset(),
});
</script>

<template>
    <main class="min-h-screen bg-zinc-50 px-6 py-10 text-zinc-950">
        <section class="mx-auto max-w-5xl">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-semibold">員工管理</h1>
                    <p class="mt-2 text-sm text-zinc-600">建立帳號並查看目前員工</p>
                </div>
                <a class="rounded border border-zinc-200 bg-white px-3 py-2 text-sm" href="/my-schedule">回我的班表</a>
            </div>

            <form class="mt-6 grid gap-4 rounded border border-zinc-200 bg-white p-4 md:grid-cols-5" @submit.prevent="submit">
                <div>
                    <label class="block text-sm font-medium" for="name">姓名</label>
                    <input
                        id="name"
                        v-model="form.name"
                        class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                        type="text"
                        autocomplete="name"
                    >
                    <p v-if="form.errors.name" class="mt-1 text-sm text-red-600">{{ form.errors.name }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium" for="email">Email</label>
                    <input
                        id="email"
                        v-model="form.email"
                        class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                        type="email"
                        autocomplete="email"
                    >
                    <p v-if="form.errors.email" class="mt-1 text-sm text-red-600">{{ form.errors.email }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium" for="password">密碼</label>
                    <input
                        id="password"
                        v-model="form.password"
                        class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                        type="password"
                        autocomplete="new-password"
                    >
                    <p v-if="form.errors.password" class="mt-1 text-sm text-red-600">{{ form.errors.password }}</p>
                </div>

                <div>
                    <label class="block text-sm font-medium" for="employee_type">類型</label>
                    <select
                        id="employee_type"
                        v-model="form.employee_type"
                        class="mt-1 w-full rounded border border-zinc-200 px-3 py-2 text-sm outline-none focus:border-zinc-400"
                    >
                        <option value="manager">管理職</option>
                        <option value="full_time">正職</option>
                        <option value="part_time">兼職</option>
                    </select>
                    <p v-if="form.errors.employee_type" class="mt-1 text-sm text-red-600">{{ form.errors.employee_type }}</p>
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
                            <th class="px-4 py-3 font-medium">姓名</th>
                            <th class="px-4 py-3 font-medium">Email</th>
                            <th class="px-4 py-3 font-medium">類型</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="employee in employees" :key="employee.id" class="border-t border-zinc-100">
                            <td class="px-4 py-3">{{ employee.name }}</td>
                            <td class="px-4 py-3">{{ employee.email }}</td>
                            <td class="px-4 py-3">{{ typeLabel(employee.employee_type) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</template>
