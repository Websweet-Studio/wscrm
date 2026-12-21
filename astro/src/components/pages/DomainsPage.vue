<script setup lang="ts">
import { provide } from 'vue';
import DomainsPage from '@/pages/Public/Domains/Index.vue';
import { PAGE_KEY } from '../../shims/inertia';

const props = defineProps<{ page: Record<string, any>; data: Record<string, any> }>();
provide(PAGE_KEY, props.page);
</script>

<template>
    <DomainsPage v-bind="data" />
</template>
