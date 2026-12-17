<template>
	<n-layout class="layout" :position="fixedMenu" has-sider>
		<n-layout-sider
			v-if="
				!isMobile &&
				isMixMenuNoneSub &&
				(navMode === 'vertical' || navMode === 'horizontal-mix')
			"
			show-trigger="bar"
			@collapse="collapsed = true"
			:position="fixedMenu"
			@expand="collapsed = false"
			:collapsed="collapsed"
			collapse-mode="width"
			:collapsed-width="64"
			:width="leftMenuWidth"
			:native-scrollbar="false"
			:inverted="inverted"
			class="layout-sider"
		>
			<Logo :collapsed="collapsed" />
			<AsideMenu v-model:collapsed="collapsed" v-model:location="getMenuLocation" />
		</n-layout-sider>

		<n-drawer
			v-model:show="showSideDrawder"
			:width="menuSetting.menuWidth"
			:placement="'left'"
			class="layout-side-drawer"
		>
			<Logo :collapsed="collapsed" />
			<AsideMenu @clickMenuItem="collapsed = false" />
		</n-drawer>

		<n-watermark
			:content="`${userStore.username}`"
			cross
			fullscreen
			:font-size="16"
			:line-height="16"
			:width="385"
			:height="385"
			:x-offset="0"
			:y-offset="60"
			:rotate="-15"
		/>

		<n-layout :inverted="inverted">
			<n-layout-header :inverted="getHeaderInverted" :position="fixedHeader">
				<PageHeader v-model:collapsed="collapsed" :inverted="inverted" />
			</n-layout-header>

			<n-layout-content
				class="layout-content"
				:class="{ 'layout-default-background': getDarkTheme === false }"
			>
				<div
					class="layout-content-main"
					:class="{
						'layout-content-main-fix': fixedMulti,
						'fluid-header': fixedHeader === 'static',
					}"
				>
					<TabsView v-if="isMultiTabs" :collapsed="collapsed" />
					<div
						class="main-view"
						:class="{
							'main-view-fix': fixedMulti,
							noMultiTabs: !isMultiTabs,
							'mt-3': !isMultiTabs,
						}"
					>
						<MainView />
					</div>
				</div>
			</n-layout-content>
			<n-back-top :right="100" />
		</n-layout>
	</n-layout>
</template>

<script lang="ts" setup>
import { Logo } from './components/Logo';
import { TabsView } from './components/TabsView';
import { MainView } from './components/Main';
import { AsideMenu } from './components/Menu';
import { PageHeader } from './components/Header';
import { useProjectSetting } from '@/hooks/setting/useProjectSetting';
import { useDesignSetting } from '@/hooks/setting/useDesignSetting';
import { useRoute } from 'vue-router';
import { useProjectSettingStore } from '@/store/modules/projectSetting';
import { useUserStore } from '@/store/modules/user';
import { createBreakpointListen } from '@/hooks/event/useBreakpoint';

const { getDarkTheme } = useDesignSetting();
const {
	// getShowFooter,
	navMode,
	navTheme,
	headerSetting,
	menuSetting,
	multiTabsSetting,
} = useProjectSetting();

const userStore = useUserStore();

const settingStore = useProjectSettingStore();

const collapsed = ref<boolean>(false);

const isMobile = computed<boolean>({
	get: () => settingStore.getIsMobile,
	set: (val) => settingStore.setIsMobile(val),
});

const fixedHeader = computed(() => {
	return headerSetting.value.fixed ? 'absolute' : 'static';
});

const isMixMenuNoneSub = computed(() => {
	const mixMenu = settingStore.menuSetting.mixMenu;
	const currentRoute = useRoute();
	if (navMode.value != 'horizontal-mix') return true;
	if (navMode.value === 'horizontal-mix' && mixMenu && currentRoute.meta.isRoot) {
		return false;
	}
	return true;
});

const fixedMenu = computed(() => {
	return headerSetting.value.fixed ? 'absolute' : 'static';
});

const isMultiTabs = computed(() => {
	return multiTabsSetting.value.show;
});

const fixedMulti = computed(() => {
	return multiTabsSetting.value.fixed;
});

const inverted = computed(() => {
	return ['dark', 'header-dark'].includes(navTheme.value);
});

const getHeaderInverted = computed(() => {
	return ['light', 'header-dark'].includes(navTheme.value) ? inverted.value : !inverted.value;
});

const leftMenuWidth = computed(() => {
	return collapsed.value ? menuSetting.value.minMenuWidth : menuSetting.value.menuWidth;
});

const getMenuLocation = computed(() => {
	return 'left';
});

// // 控制显示或隐藏移动端侧边栏
const showSideDrawder = computed({
	get: () => isMobile.value && collapsed.value,
	set: (val) => (collapsed.value = val),
});

//判断是否触发移动端模式
const checkMobileMode = () => {
	if (document.body.clientWidth <= menuSetting.value.mobileWidth) {
		isMobile.value = true;
	} else {
		isMobile.value = false;
	}
	collapsed.value = false;
};

const watchWidth = () => {
	const Width = document.body.clientWidth;
	if (Width <= 950) {
		collapsed.value = true;
	} else collapsed.value = false;

	checkMobileMode();
};

onMounted(() => {
	checkMobileMode();
	createBreakpointListen();

	window.addEventListener('resize', watchWidth);
	window['$loading'].finish();
});
</script>

<style lang="less">
.layout-side-drawer {
	background-color: rgb(0, 20, 40);

	.layout-sider {
		min-height: 100vh;
		box-shadow: 2px 0 8px 0 rgb(29 35 41 / 5%);
		position: relative;
		z-index: 13;
		transition: all 0.2s ease-in-out;
	}
}
</style>
<style lang="less" scoped>
.layout {
	display: flex;
	flex-direction: row;
	flex: auto;

	&-default-background {
		background: #f5f7f9;
	}

	.layout-sider {
		min-height: 100vh;
		box-shadow: 2px 0 8px 0 rgb(29 35 41 / 5%);
		position: relative;
		z-index: 13;
		transition: all 0.2s ease-in-out;
	}

	.layout-sider-fix {
		position: fixed;
		top: 0;
		left: 0;
	}

	.ant-layout {
		overflow: hidden;
	}

	.layout-right-fix {
		overflow-x: hidden;
		padding-left: 200px;
		min-height: 100vh;
		transition: all 0.2s ease-in-out;
	}

	.layout-content {
		flex: auto;
		min-height: 100vh;
	}

	.n-layout-header.n-layout-header--absolute-positioned {
		z-index: 11;
	}

	.n-layout-footer {
		background: none;
	}
}

.layout-content-main {
	margin: 0 10px 10px;
	position: relative;
	padding-top: 64px;
}

.layout-content-main-fix {
	padding-top: 64px;
}

.fluid-header {
	padding-top: 0;
}

.main-view-fix {
	padding-top: 44px;
}

.noMultiTabs {
	padding-top: 0;
}
</style>
