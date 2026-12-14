<template>
	<div class="view-account">
		<div class="view-account-container">
			<div class="view-account-top flex items-center">
				<n-space align="center">
					<div class="view-account-top-logo">
						<img :src="accountLogoImage" alt="" />
					</div>
					<div class="view-account-top-logo-text">{{ globSetting.title }}</div>
				</n-space>

				<div class="view-account-top-desc mt-6 mb-6 align-center">
					{{ globSetting.version }}
				</div>
				<n-form
					ref="loginFormRef"
					label-placement="left"
					size="large"
					:model="reactiveData.form"
					:rules="rules"
				>
					<n-form-item path="username">
						<n-input
							v-model:value="reactiveData.form.username"
							@keydown.enter="handleSubmit"
							placeholder="请输入手机号或邮箱"
						>
							<template #prefix>
								<n-icon size="18" color="#808695">
									<PersonOutline />
								</n-icon>
							</template>
						</n-input>
					</n-form-item>
					<n-form-item path="password">
						<n-input
							v-model:value="reactiveData.form.password"
							@keydown.enter="handleSubmit"
							type="password"
							showPasswordOn="click"
							placeholder="请输入密码"
							:input-props="{
								autocomplete: 'off',
							}"
						>
							<template #prefix>
								<n-icon size="18" color="#808695">
									<LockClosedOutline />
								</n-icon>
							</template>
						</n-input>
					</n-form-item>
					<div class="mb-2">
						<n-button
							type="primary"
							@click="handleSubmit"
							:loading="reactiveData.loading"
							block
						>
							登录
						</n-button>
					</div>
				</n-form>
			</div>
		</div>
	</div>
</template>

<script lang="ts" setup>
import { ResultEnum } from '@/enums/httpEnum';
import { PageEnum } from '@/enums/pageEnum';
import accountLogoImage from '@/assets/images/logo.png';
import { PersonOutline, LockClosedOutline } from '@vicons/ionicons5';

const globSetting = useGlobSetting();

const userStore = useUserStore();
const asyncRouteStore = useAsyncRouteStore();

const loginFormRef = useTemplateRef('loginFormRef');

const reactiveData = reactive({
	loading: false,
	form: {
		username: '',
		password: '',
	},
});

const rules = {
	username: { required: true, message: '请输入手机号或邮箱', trigger: 'blur' },
	password: { required: true, message: '请输入密码', trigger: 'blur' },
};

const route = useRoute();
const router = useRouter();

function handleSubmit(e: Event) {
	e.preventDefault();
	loginFormRef.value?.validate(async (errors) => {
		if (errors) {
			return window.$message.error('请输入手机号或邮箱及密码');
		}

		window.$message.loading('登录中...');
		reactiveData.loading = true;
		try {
			const { ret, msg } = await userStore.login(reactiveData.form);
			window.$message.destroyAll();
			if (ret === ResultEnum.SUCCESS) {
				window.$message.success('登录成功，即将进入系统');
				asyncRouteStore.resetRoutes(router);
				const redirectUrl =
					route.name === PageEnum.BASE_LOGIN_NAME
						? PageEnum.BASE_HOME_REDIRECT
						: decodeURIComponent(
								(route.query?.redirect || PageEnum.BASE_HOME_REDIRECT) as string
							);
				await router.replace(redirectUrl);
			} else {
				window.$message.info(msg || '登录失败');
			}
		} catch (error) {
			window.$message.destroyAll();
			window.$message.error(error instanceof Error ? error.message : '登录失败，请稍后重试');
		} finally {
			reactiveData.loading = false;
		}
	});
}
</script>

<style lang="less" scoped>
.view-account {
	display: flex;
	flex-direction: column;
	height: 100vh;
	overflow: auto;

	&-container {
		padding: 64px 0;
		margin: 0 auto;
	}

	&-top {
		flex-flow: column nowrap;

		&-logo {
			width: 60px;
			height: auto;

			img {
				width: 100%;
				height: 100%;
			}

			&-text {
				font-size: 40px;
			}
		}

		&-desc {
			font-size: 14px;
			color: #808695;
		}
	}
}

@media (min-width: 768px) {
	.view-account {
		background-image: url('../assets/images/login.svg');
		background-repeat: no-repeat;
		background-position: 50%;
		background-size: 100%;
	}
}
</style>
