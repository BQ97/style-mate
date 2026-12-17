import * as echarts from 'echarts/core';

import {
	BarChart,
	LineChart,
	PieChart,
	MapChart,
	HeatmapChart,
	PictorialBarChart,
	RadarChart,
	ScatterChart,
} from 'echarts/charts';

import {
	TitleComponent,
	TooltipComponent,
	GridComponent,
	PolarComponent,
	AriaComponent,
	ParallelComponent,
	LegendComponent,
	RadarComponent,
	ToolboxComponent,
	DataZoomComponent,
	VisualMapComponent,
	TimelineComponent,
	CalendarComponent,
	GraphicComponent,
} from 'echarts/components';

import { SVGRenderer, CanvasRenderer } from 'echarts/renderers';
import { UniversalTransition } from 'echarts/features';

echarts.use([
	LegendComponent,
	TitleComponent,
	TooltipComponent,
	GridComponent,
	PolarComponent,
	AriaComponent,
	ParallelComponent,
	BarChart,
	LineChart,
	UniversalTransition,
	HeatmapChart,
	PieChart,
	MapChart,
	RadarChart,
	ScatterChart,
	SVGRenderer,
	CanvasRenderer,
	PictorialBarChart,
	RadarComponent,
	ToolboxComponent,
	DataZoomComponent,
	VisualMapComponent,
	TimelineComponent,
	CalendarComponent,
	GraphicComponent,
]);

export default echarts;
