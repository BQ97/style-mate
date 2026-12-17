<template>
	<n-card :bordered="false" class="h-full">
		<template #header>
			<div class="text-base font-semibold text-slate-950">合同到期提醒</div>
		</template>
		<template #header-extra>
			<n-button text type="primary" size="small">更多</n-button>
		</template>

		<div class="flex flex-col gap-2.5">
			<div v-for="item in reminders" :key="item.id" class="flex items-center gap-2.5">
				<div
					class="h-13 w-18 flex-shrink-0 rounded-2 bg-gradient-to-br from-slate-200 to-slate-300"
				></div>
				<div class="min-w-0 flex-1">
					<div
						class="overflow-hidden text-ellipsis whitespace-nowrap text-sm font-semibold text-slate-950"
					>
						{{ item.name }}
					</div>
					<div class="mt-1 text-xs text-slate-500">合同编号：{{ item.contractNo }}</div>
				</div>
				<div class="flex-shrink-0 text-right">
					<n-tag size="small" :type="getTagType(item.status)">
						{{ item.remainLabel }}
					</n-tag>
					<div class="mt-1.5 text-xs text-slate-400">{{ item.date }}</div>
				</div>
			</div>
		</div>
	</n-card>
</template>
<script setup lang="ts">
interface ContractReminder {
	id: number;
	name: string;
	contractNo: string;
	date: string;
	remainLabel: string;
	status: 'danger' | 'warning' | 'default';
}

const reminders: ContractReminder[] = [
	{
		id: 1,
		name: '幸福里小区 3栋1802',
		contractNo: 'HT20240520001',
		date: '2024-05-27',
		remainLabel: '7天后到期',
		status: 'danger',
	},
	{
		id: 2,
		name: '阳光城 8栋1单元902',
		contractNo: 'HT20240515002',
		date: '2024-06-04',
		remainLabel: '15天后到期',
		status: 'warning',
	},
	{
		id: 3,
		name: '中正悦湾 5号楼602',
		contractNo: 'HT20240429003',
		date: '2024-06-19',
		remainLabel: '30天后到期',
		status: 'default',
	},
	{
		id: 4,
		name: '白云小区 2号楼401',
		contractNo: 'HT20240428004',
		date: '2024-05-18',
		remainLabel: '已到期',
		status: 'default',
	},
];

function getTagType(status: ContractReminder['status']) {
	if (status === 'danger') return 'error';
	if (status === 'warning') return 'warning';
	return 'default';
}
</script>
