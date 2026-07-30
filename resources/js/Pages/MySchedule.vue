<script setup>
defineProps({
    message: {
        type: String,
        required: true,
    },
});
</script>

<template>
    <main class="min-h-screen bg-zinc-50 px-6 py-10 text-zinc-950">
        <section class="mx-auto max-w-3xl">
            <h1 class="text-2xl font-semibold">我的班表</h1>
            <p class="mt-4 rounded border border-zinc-200 bg-white p-4 text-sm text-zinc-600">
                {{ message }}
            </p>
        </section>
    </main>
</template>
