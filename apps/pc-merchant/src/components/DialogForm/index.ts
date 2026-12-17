import { FormProps } from '@/components/Form';
import type { DynamicProps } from '/#/utils';

import DialogForm from './DialogForm.vue';

export { DialogForm };

export type TDialogFormConfig = Partial<DynamicProps<FormProps>>;

export type DialogFormRef = InstanceType<typeof DialogForm>;
