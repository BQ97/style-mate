export function usePrintDoc(el: HTMLElement | string) {
	return function () {
		const dom = typeof el === 'string' ? document.querySelector<HTMLElement>(el)! : el;

		// 创建iframe
		const iframe = document.createElement('iframe');

		// 设置iframe样式
		iframe.setAttribute('id', 'print-box');
		iframe.setAttribute(
			'style',
			'position:absolute;width:0px;height:0px;left:-500px;top:-500px;'
		);
		// 在页面插入iframe
		document.body.appendChild(iframe);

		iframe.onload = () => {
			// 获取iframe内的html
			const iframeDoc = iframe.contentWindow!.document;
			// 经需要打印的DOM插入iframe
			const printMain = iframeDoc.createElement('div');
			printMain.setAttribute('id', 'print-box');
			printMain.innerHTML = dom.outerHTML;
			iframeDoc.body.appendChild(printMain!);
			iframeDoc.body.style.margin = '0';
			iframeDoc.body.style.padding = '0';
			iframeDoc.body.style.height = 'auto';
			// 设置iframe内的header，添加样式文件
			iframeDoc.head.innerHTML = document.head.innerHTML;
			// 使iframe失去焦点
			iframe.contentWindow?.focus();
			// 调用iframe的打印方法
			iframe.contentWindow?.print();

			iframe.contentWindow!.onafterprint = () => {
				// 关闭iframe
				const a = iframeDoc.close();
				const r = document.body.removeChild(iframe);
				console.log({ a, r });
			};
		};
	};
}
