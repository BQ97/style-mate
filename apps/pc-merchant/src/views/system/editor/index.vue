<template>
	<n-card title="富文本">
		<rich-editor v-model:content="content"></rich-editor>
	</n-card>
</template>

<script setup lang="ts">
const content = ref('');
</script>
