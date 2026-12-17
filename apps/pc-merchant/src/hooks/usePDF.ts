import { getDocument, PDFPageProxy, GlobalWorkerOptions } from 'pdfjs-dist';

const workerSrc = new URL('@/assets/pdf.worker.js', import.meta.url).href;

GlobalWorkerOptions.workerSrc = workerSrc;

export async function usePDF(
	el: HTMLDivElement | string,
	src: string,
	callback?: (option: { canvas: HTMLCanvasElement; PDFPage: PDFPageProxy; index: number }) => void
) {
	const dom = typeof el === 'string' ? window.document.querySelector<HTMLDivElement>(el)! : el;

	const pdf = await getDocument({ url: src }).promise;

	const totalPages = pdf.numPages;

	for (let i = 1; i <= totalPages; i++) {
		const page = await pdf.getPage(i);
		const pixelRatio = window.devicePixelRatio;
		const viewport = page.getViewport({ scale: pixelRatio });
		const divPage = window.document.createElement('div'); // canvas的外层div
		// 使用canvas渲染
		const canvas = divPage.appendChild(window.document.createElement('canvas'));

		divPage.style.width = viewport.width * pixelRatio + 'px'; // 计算宽度
		divPage.style.height = viewport.height * pixelRatio + 'px';
		divPage.style.padding = '10px';

		canvas.dataset.page = i + '';

		dom.appendChild(divPage);

		canvas.width = viewport.width * pixelRatio - 20; // 计算宽度
		canvas.height = viewport.height * pixelRatio - 20;

		await page.render({
			canvas,
			canvasContext: canvas.getContext('2d')!,
			viewport: viewport,
			transform: [pixelRatio, 0, 0, pixelRatio, 0, 0],
		}).promise; // 一页一页的渲染

		callback?.({ canvas, PDFPage: page, index: i });
	}

	return totalPages;
}
