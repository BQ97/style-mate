<script setup lang="ts">
import { getAdminDashboardOverview } from '@/api/admin/dashboard';
import { getSafeDashboardCounts } from '@/utils/adminDashboard';

const overview = ref<Record<string, unknown>>({});
const loading = ref(false);
const errorMessage = ref('');
const counts = computed(() => getSafeDashboardCounts(overview.value));

async function loadOverview() {
	loading.value = true;
	errorMessage.value = '';
	try {
		overview.value = await getAdminDashboardOverview();
	} catch (error) {
		errorMessage.value = error instanceof Error ? error.message : '工作台数据加载失败';
	} finally {
		loading.value = false;
	}
}

onMounted(() => {
	void loadOverview();
});
</script>

<template>
	<div class="flex flex-col gap-4">
		<n-card title="后台工作台" :bordered="false">
			<p class="text-gray-500">平台汇总数据</p>
			<n-alert v-if="errorMessage" class="mb-4" type="error" :title="errorMessage" />
			<n-spin :show="loading">
				<div
					v-if="counts.length"
					class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4"
				>
					<n-card v-for="count in counts" :key="count.key" size="small">
						<div class="text-sm text-gray-500">{{ count.key }}</div>
						<div class="mt-2 text-2xl font-semibold">{{ count.value }}</div>
					</n-card>
				</div>
				<n-empty
					v-else-if="!loading && !errorMessage"
					description="接口暂未提供可展示的汇总数量"
				/>
			</n-spin>
			<div class="mt-4">
				<n-button :loading="loading" @click="loadOverview">刷新</n-button>
			</div>
		</n-card>
	</div>
</template>
