import { compressImage } from '@/utils';

type AcceptInput = string | string[];

export interface ChooseCommonOptions {
	accept?: AcceptInput;
	multiple?: boolean;
	capture?: 'user' | 'environment';
	directory?: boolean;
}

export type ChooseResult = File[];

function toAcceptString(accept?: AcceptInput): string {
	if (!accept) {
		return '';
	}

	return Array.isArray(accept)
		? accept
				.map((item) => item.trim())
				.filter(Boolean)
				.join(',')
		: accept;
}

function openFilePicker(options: ChooseCommonOptions = {}): Promise<ChooseResult> {
	return new Promise((resolve) => {
		const input = document.createElement('input');
		input.type = 'file';
		input.style.display = 'none';

		if (options.multiple) {
			input.multiple = true;
		}

		const accept = toAcceptString(options.accept);
		if (accept) {
			input.accept = accept;
		}

		if (options.capture) {
			input.setAttribute('capture', options.capture);
		}

		if (options.directory) {
			input.setAttribute('webkitdirectory', 'true');
		}

		document.body.appendChild(input);

		let settled = false;

		const cleanup = () => {
			input.removeEventListener('change', onChange);
			window.removeEventListener('focus', onFocus);
			if (input.parentNode) {
				input.parentNode.removeChild(input);
			}
		};

		const done = (files: ChooseResult) => {
			if (settled) {
				return;
			}
			settled = true;
			cleanup();
			resolve(files);
		};

		const onChange = () => {
			done(Array.from(input.files || []));
		};

		const onFocus = () => {
			setTimeout(() => {
				if (!settled) {
					done([]);
				}
			}, 300);
		};

		input.addEventListener('change', onChange, { once: true });
		window.addEventListener('focus', onFocus, { once: true });

		input.click();
	});
}

function createChooser(defaultAccept?: AcceptInput) {
	return (options: ChooseCommonOptions = {}): Promise<ChooseResult> => {
		const mergedOptions: ChooseCommonOptions = {
			...options,
			accept: options.accept || defaultAccept,
		};

		return openFilePicker(mergedOptions);
	};
}

/**
 * 统一的文件选择 Hook：
 * - chooseFile: 默认不过滤类型，可通过 accept 指定
 * - chooseImage: 默认 image/*
 * - chooseVideo: 默认 video/*
 */
export function useChooseFile() {
	const chooseFile = createChooser();
	const _chooseImage = createChooser('image/*');
	const chooseVideo = createChooser('video/*');

	return {
		chooseFile,
		chooseImage: (option?: Omit<ChooseCommonOptions, 'accept'>) =>
			_chooseImage(option)
				.then((files) => Promise.allSettled(files.map((file) => compressImage(file))))
				.then((results) => results.map((r) => (r.status === 'fulfilled' ? r.value : null)))
				.then(
					(files) => files.filter((file): file is File => file !== null) as ChooseResult
				),
		chooseVideo,
	};
}
