import { BarChart, LineChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import { init, use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';

use([BarChart, LineChart, GridComponent, TooltipComponent, CanvasRenderer]);

const css = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();

const numberFormat = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

/**
 * Opsi grafik pemakaian per gudang. Warna diambil dari token CSS supaya
 * tidak ada nilai warna yang ditulis di sini.
 */
function buildOption(rows, labels) {
    const graphite = css('--graphite');
    const mill = css('--mill');
    const rule = css('--rule');
    const sheet = css('--sheet');
    const font = getComputedStyle(document.body).fontFamily;

    return {
        animation: false,
        textStyle: { fontFamily: font, color: mill, fontSize: 12 },
        grid: { left: 8, right: 8, top: 24, bottom: 4, containLabel: true },
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'none' },
            backgroundColor: sheet,
            borderColor: rule,
            textStyle: { color: graphite, fontFamily: font, fontSize: 12.5 },
            formatter: (params) => {
                const lines = params.map((p) => `${p.seriesName}: <b>${numberFormat.format(p.value)} t</b>`);

                return `${params[0].axisValue}<br>${lines.join('<br>')}`;
            },
        },
        xAxis: {
            type: 'category',
            data: rows.map((row) => row.code),
            axisLine: { lineStyle: { color: rule } },
            axisTick: { show: false },
            axisLabel: { color: mill, fontSize: 12 },
        },
        yAxis: {
            type: 'value',
            name: 't',
            nameTextStyle: { color: mill, fontSize: 12, align: 'right' },
            axisLabel: {
                color: mill,
                fontSize: 12,
                formatter: (value) => new Intl.NumberFormat('id-ID').format(value),
            },
            splitLine: { lineStyle: { color: rule } },
        },
        series: [
            {
                name: labels.current,
                type: 'bar',
                barWidth: 32,
                itemStyle: { color: graphite },
                data: rows.map((row) => row.current),
            },
            {
                name: labels.average,
                type: 'line',
                symbol: 'rect',
                symbolSize: [48, 2],
                lineStyle: { width: 0 },
                itemStyle: { color: mill },
                data: rows.map((row) => row.average),
                z: 10,
            },
        ],
    };
}

export function mountUsageChart(element, rows, labels) {
    const chart = init(element, null, { renderer: 'canvas' });
    chart.setOption(buildOption(rows, labels));

    const observer = new ResizeObserver(() => chart.resize());
    observer.observe(element);

    return () => {
        observer.disconnect();
        chart.dispose();
    };
}
