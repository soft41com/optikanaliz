import {
  Chart as ChartJS,
  Title,
  Tooltip,
  Legend,
  BarElement,
  LineElement,
  PointElement,
  ArcElement,
  CategoryScale,
  LinearScale,
  RadialLinearScale,
  Filler,
  BarController,
  LineController,
  RadarController,
  DoughnutController,
} from 'chart.js'

ChartJS.register(
  Title,
  Tooltip,
  Legend,
  BarElement,
  LineElement,
  PointElement,
  ArcElement,
  CategoryScale,
  LinearScale,
  RadialLinearScale,
  Filler,
  BarController,
  LineController,
  RadarController,
  DoughnutController
)

export function downloadChartPng(chartComponentRef, filename = 'grafik.png') {
  const chart = chartComponentRef?.value?.chart
  if (!chart) return
  const link = document.createElement('a')
  link.href = chart.toBase64Image('image/png', 1.0)
  link.download = filename
  link.click()
}
