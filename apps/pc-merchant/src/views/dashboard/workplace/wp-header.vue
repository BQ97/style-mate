<template>
	<n-card :bordered="false">
		<n-space align="center" justify="space-between">
			<div>
				<div class="text-lg">您好，{{ userStore.info.name }}</div>
				<div class="text-gray-500">欢迎访问房屋租赁管理系统，祝您工作顺利！</div>
			</div>
			<n-space align="center" justify="center">
				<div>{{ formatedDate }}</div>
				<div>星期{{ weekday }}</div>
				<div>
					<n-icon color="#ffbb33" :size="20">
						<SunnyOutline />
					</n-icon>
				</div>
				<div>26℃</div>
				<div>|</div>
				<div>太原市</div>
			</n-space>
		</n-space>
	</n-card>
</template>
<script lang="ts" setup>
import { formatToDate } from '@/utils/dateUtil';
import { SunnyOutline } from '@vicons/ionicons5';

const userStore = useUserStore();

const currentDateObj = new Date();
const formatedDate = formatToDate(currentDateObj, 'yyyy年MM月dd日');
const weekday = ['日', '一', '二', '三', '四', '五', '六'][currentDateObj.getDay()];
</script>
