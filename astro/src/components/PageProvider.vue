<script setup lang="ts">
import { provide } from 'vue';
import { PAGE_KEY } from '../../shims/inertia';

const props = defineProps<{
    page: Record<string, any>;
    data: Record<string, any>;
}>();

provide(PAGE_KEY, props.page);
</script>

<template>
    <slot :data="data" />
</template>
