<script setup lang="ts">
import type { FormInst, FormRules } from 'naive-ui';
import { getAdminProfile, updateAdminProfile, type AdminProfile } from '@/api/admin/profile';
import { useUserStore } from '@/store/modules/user';

const userStore = useUserStore();
const formRef = ref<FormInst | null>(null);
const profile = ref<AdminProfile | null>(null);
const loading = ref(false);
const saving = ref(false);
const errorMessage = ref('');
const form = reactive({
	name: '',
	nickname: '',
});

const rules: FormRules = {
	name: [{ max: 100, message: '姓名不能超过 100 个字符', trigger: ['input', 'blur'] }],
	nickname: [{ max: 100, message: '昵称不能超过 100 个字符', trigger: ['input', 'blur'] }],
};

async function loadProfile() {
	loading.value = true;
	errorMessage.value = '';
	try {
		const response = await getAdminProfile();
		profile.value = response.admin;
		form.name = response.admin.name ?? '';
		form.nickname = response.admin.nickname ?? '';
	} catch (error) {
		errorMessage.value = error instanceof Error ? error.message : '管理员资料加载失败';
	} finally {
		loading.value = false;
	}
}

async function saveProfile() {
	try {
		await formRef.value?.validate();
	} catch {
		return;
	}
	saving.value = true;
	errorMessage.value = '';
	try {
		const response = await updateAdminProfile({
			name: form.name || null,
			nickname: form.nickname || null,
		});
		profile.value = response.admin;
		form.name = response.admin.name ?? '';
		form.nickname = response.admin.nickname ?? '';
		userStore.setUserInfo({ ...userStore.info, ...response.admin });
		window.$message.success('个人资料已保存');
	} catch (error) {
		errorMessage.value = error instanceof Error ? error.message : '个人资料保存失败';
	} finally {
		saving.value = false;
	}
}

onMounted(() => {
	void loadProfile();
});
</script>

<template>
	<n-card title="管理员个人资料" :bordered="false">
		<n-alert v-if="errorMessage" class="mb-4" type="error" :title="errorMessage" />
		<n-spin :show="loading">
			<n-form
				ref="formRef"
				:model="form"
				:rules="rules"
				label-placement="left"
				label-width="100"
			>
				<n-form-item label="管理员编号">
					<n-input :value="profile?.id == null ? '' : String(profile.id)" disabled />
				</n-form-item>
				<n-form-item label="手机号">
					<n-input :value="profile?.mobile ?? ''" disabled />
				</n-form-item>
				<n-form-item label="姓名" path="name">
					<n-input v-model:value="form.name" maxlength="100" show-count />
				</n-form-item>
				<n-form-item label="昵称" path="nickname">
					<n-input v-model:value="form.nickname" maxlength="100" show-count />
				</n-form-item>
				<n-space>
					<n-button
						type="primary"
						:loading="saving"
						:disabled="loading || !profile"
						@click="saveProfile"
					>
						保存
					</n-button>
					<n-button :disabled="loading" @click="loadProfile">重新加载</n-button>
				</n-space>
			</n-form>
		</n-spin>
	</n-card>
</template>
