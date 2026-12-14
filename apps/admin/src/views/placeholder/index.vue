<script setup lang="ts">
import { useRoute } from 'vue-router';

const route = useRoute();
</script>

<template>
	<n-card :title="String(route.meta.title)" :bordered="false">
		<p class="text-gray-500">{{ route.meta.description }}</p>
		<n-empty class="py-12" description="页面待开发" />
	</n-card>
</template>
