<script lang="ts" setup>
import { ref } from 'vue';
import CategoryPanel from './components/CategoryPanel.vue';
import TagPanel from './components/TagPanel.vue';

type TaxonomyTab = 'category' | 'tag';

const activeTab = ref<TaxonomyTab>('category');
</script>

<template>
	<n-card :bordered="false" class="h-full">
		<template #header>
			<div class="flex flex-col gap-1">
				<div class="text-base font-semibold">分类与标签</div>
				<div class="text-xs text-slate-500">
					维护衣物识别、数字衣橱与 AI 穿搭使用的分类与标签选项。
				</div>
			</div>
		</template>
		<n-tabs v-model:value="activeTab" type="segment" class="mb-4">
			<n-tab name="category">分类管理</n-tab>
			<n-tab name="tag">标签管理</n-tab>
		</n-tabs>
		<CategoryPanel v-if="activeTab === 'category'" />
		<TagPanel v-else />
	</n-card>
</template>
