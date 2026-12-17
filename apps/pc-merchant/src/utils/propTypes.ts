import { CSSProperties, VNodeChild } from 'vue';
import VueTypes, { toValidableType } from 'vue-types';

export type VueNode = VNodeChild | JSX.Element;

export class propTypes extends VueTypes {
	static get style() {
		return toValidableType<CSSProperties>('style', {
			// @ts-ignore
			type: [String, Object],
			default: undefined,
		});
	}

	static get VNodeChild() {
		return toValidableType<VueNode>('VNodeChild', {
			type: undefined,
		});
	}
}
