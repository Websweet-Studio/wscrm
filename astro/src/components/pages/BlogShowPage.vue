<script setup lang="ts">
import { provide } from 'vue';
import BlogShow from '@/pages/Blog/Show.vue';
import { PAGE_KEY } from '../../shims/inertia';

const props = defineProps<{ page: Record<string, any>; data: Record<string, any> }>();
provide(PAGE_KEY, props.page);
</script>

<template>
    <BlogShow v-bind="data" />
</template>
