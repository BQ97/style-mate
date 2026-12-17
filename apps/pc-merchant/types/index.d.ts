/// <reference types="vite-plus/client" />
/// <reference types="naive-ui/volar.d.ts" />
/// <reference types="../auto-imports.d.ts" />
declare interface Fn<T = any, R = T> {
	(...arg: T[]): R;
}

declare interface PromiseFn<T = any, R = T> {
	(...arg: T[]): Promise<R>;
}

declare type RefType<T> = T | null;

declare type LabelValueOptions = {
	label: string;
	value: any;
	disabled: boolean;
	[key: string]: string | number | boolean;
}[];

declare type EmitType = (event: string, ...args: any[]) => void;

declare type TargetContext = '_self' | '_blank';

declare interface ComponentElRef<T extends HTMLElement = HTMLDivElement> {
	$el: T;
}

declare type ComponentRef<T extends HTMLElement = HTMLDivElement> = ComponentElRef<T> | null;

declare type ElRef<T extends HTMLElement = HTMLDivElement> = Nullable<T>;

declare type ArrayToMap<T extends readonly any[] | any[], K extends keyof T[number]> = {
	[Item in T[number] as Item[K]]: Item;
};

declare type TPageResult<T = any> = {
	data: T[];
	total: number;
	current_page: number;
	per_page: number;
	last_page: number;
	[key: string]: any;
};
