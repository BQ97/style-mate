<script setup lang="ts">
import {
	WpBusinessOverview,
	WpContractReminder,
	WpHeader,
	WpPerformanceTarget,
	WpRentCollection,
	WpRoomDistribution,
	WpStat,
	WpTodo,
} from './workplace';
</script>

<template>
	<div class="flex flex-col gap-3">
		<WpHeader />
		<WpStat />

		<n-grid :col="24" :x-gap="16" class="mb-3">
			<n-grid-item :span="10">
				<WpBusinessOverview></WpBusinessOverview>
			</n-grid-item>
			<n-grid-item :span="8">
				<WpContractReminder></WpContractReminder>
			</n-grid-item>
			<n-grid-item :span="6">
				<WpTodo></WpTodo>
			</n-grid-item>
		</n-grid>

		<n-grid :col="24" :x-gap="16" class="mb-3">
			<n-grid-item :span="8">
				<WpRoomDistribution></WpRoomDistribution>
			</n-grid-item>
			<n-grid-item :span="8">
				<WpRentCollection></WpRentCollection>
			</n-grid-item>
			<n-grid-item :span="8">
				<WpPerformanceTarget></WpPerformanceTarget>
			</n-grid-item>
		</n-grid>
	</div>
</template>
