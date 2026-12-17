<template>
	<n-loading-bar-provider>
		<n-dialog-provider>
			<n-notification-provider>
				<n-message-provider>
					<template #default>
						<slot></slot>
					</template>
				</n-message-provider>
			</n-notification-provider>
		</n-dialog-provider>
	</n-loading-bar-provider>
</template>

<script lang="ts">
import {
	NDialogProvider,
	NNotificationProvider,
	NMessageProvider,
	NLoadingBarProvider,
} from 'naive-ui';

export default defineComponent({
	name: 'Application',
	components: {
		NDialogProvider,
		NNotificationProvider,
		NMessageProvider,
		NLoadingBarProvider,
	},
	setup() {
		return {};
	},
});
</script>
