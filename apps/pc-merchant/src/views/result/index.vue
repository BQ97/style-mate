<template>
	<n-result class="pt-24" v-bind="route.query"></n-result>
</template>
<script lang="ts" setup>
import { useRoute } from 'vue-router';
const route = useRoute();
</script>
