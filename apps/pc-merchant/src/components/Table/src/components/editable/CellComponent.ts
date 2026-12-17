import type { Component } from 'vue';
import type { ComponentType } from '../../types/componentType';
import { componentMap } from '@/components/Table/src/componentMap';

import { h } from 'vue';

import { NPopover } from 'naive-ui';

export interface ComponentProps {
	component: ComponentType;
	rule: boolean;
	popoverVisible: boolean;
	ruleMessage: string;
}

export const CellComponent = (
	{ component, rule, ruleMessage, popoverVisible }: ComponentProps,
	{ attrs }
) => {
	const Comp = componentMap.get(component) as Component;

	const DefaultComp = h(Comp, attrs);
	if (!rule) {
		return DefaultComp;
	}
	return h(
		NPopover,
		{ 'display-directive': 'show', show: !!popoverVisible, manual: 'manual' },
		{
			trigger: () => DefaultComp,
			default: () =>
				h(
					'span',
					{
						style: {
							color: 'red',
							width: '90px',
							display: 'inline-block',
						},
					},
					{
						default: () => ruleMessage,
					}
				),
		}
	);
};
