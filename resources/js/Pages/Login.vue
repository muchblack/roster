<script setup>
import { useForm } from '@inertiajs/vue3';

const form = useForm({
    email: '',
    password: '',
});

const submit = () => {
    form.post('/login');
};
</script>

<template>
    <main class="min-h-screen bg-zinc-50 px-6 py-10 text-zinc-950">
        <section class="mx-auto max-w-md">
            <h1 class="text-2xl font-semibold">Roster</h1>
            <p class="mt-4 text-sm text-zinc-600">請使用管理職建立的員工帳號登入。</p>

            <form class="mt-6 space-y-4 rounded border border-zinc-200 bg-white p-4" @submit.prevent="submit">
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
                        autocomplete="current-password"
                    >
                    <p v-if="form.errors.password" class="mt-1 text-sm text-red-600">{{ form.errors.password }}</p>
                </div>

                <button
                    class="w-full rounded bg-zinc-950 px-4 py-2 text-sm font-medium text-white disabled:cursor-not-allowed disabled:bg-zinc-400"
                    type="submit"
                    :disabled="form.processing"
                >
                    登入
                </button>
            </form>
        </section>
    </main>
</template>
