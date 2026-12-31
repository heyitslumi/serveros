<script setup lang="ts">
defineProps<{ label: string }>();

const model = defineModel<boolean>({ default: true });
</script>

<template>
    <label
        for="remember"
        class="inline-flex cursor-pointer items-center gap-2 text-[12px]/5 text-(--au-muted) select-none"
    >
        <input
            id="remember"
            v-model="model"
            type="checkbox"
            class="size-3.5 rounded accent-current"
        />
        {{ label }}
    </label>
</template>
