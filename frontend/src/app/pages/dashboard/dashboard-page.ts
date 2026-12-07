import { AfterViewInit, Component, ElementRef, OnDestroy, ViewChild, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { RouterLink } from '@angular/router';
import { Chart, ChartConfiguration, registerables } from 'chart.js';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';

Chart.register(...registerables);

interface DashboardData {
  cards?: {
    ventas_dia: number; pedidos_activos: number; reservaciones_dia: number;
    mesas_disponibles: number; mesas_ocupadas: number; mesas_reservadas: number;
    productos_agotados: number; productos_stock_bajo: number;
  };
  salesDaily?: Array<{ fecha: string; total: number }>;
  salesMonthly?: Array<{ periodo: string; total: number }>;
  topProducts?: Array<{ nombre_producto: string; cantidad: number }>;
  paymentMethods?: Array<{ metodo_pago: string; total: number }>;
  recentOrders?: Array<{ id_pedido: number; fecha: string; hora: string; estado: string; numero_mesa: number; total: number }>;
  upcoming?: Array<{ id_reservacion: number; fecha: string; hora: string; numero_mesa: number; cliente: string; cantidad_personas: number; estado: string }>;
  alerts?: Array<{ id_producto: number; nombre_producto: string; cantidad_actual: number; stock_minimo: number }>;
  admin?: boolean;
}

@Component({
  selector: 'app-dashboard-page',
  standalone: true,
  imports: [CommonModule, RouterLink],
  templateUrl: './dashboard-page.html',
  styleUrl: './dashboard-page.css',
})
export class DashboardPage implements AfterViewInit, OnDestroy {
  @ViewChild('salesChart') salesCanvas?: ElementRef<HTMLCanvasElement>;
  @ViewChild('monthlyChart') monthlyCanvas?: ElementRef<HTMLCanvasElement>;
  @ViewChild('productsChart') productsCanvas?: ElementRef<HTMLCanvasElement>;
  @ViewChild('paymentsChart') paymentsCanvas?: ElementRef<HTMLCanvasElement>;
  @ViewChild('tablesChart') tablesCanvas?: ElementRef<HTMLCanvasElement>;
  readonly loading = signal(true);
  readonly error = signal('');
  readonly data = signal<DashboardData>({});
  readonly today = new Date().toLocaleDateString('es-MX', { weekday: 'long', day: 'numeric', month: 'long' });
  private charts: Chart[] = [];

  constructor(private api: ApiService, public auth: AuthService) {}

  async ngAfterViewInit(): Promise<void> {
    try {
      const response = await this.api.request<DashboardData>('dashboard');
      this.data.set(response.data || {});
      this.error.set('');
    } catch (cause) {
      this.error.set(cause instanceof Error ? cause.message : 'No fue posible cargar los indicadores.');
    } finally {
      this.loading.set(false);
      setTimeout(() => this.renderChart());
    }
  }

  ngOnDestroy(): void { this.charts.forEach(chart => chart.destroy()); }

  metric(key: keyof NonNullable<DashboardData['cards']>): number { return Number(this.data().cards?.[key] || 0); }
  money(value: number): string { return value.toLocaleString('es-MX', { style: 'currency', currency: 'MXN' }); }
  percent(value: number): number { return Math.min(100, value * 4); }

  private renderChart(): void {
    this.charts.forEach(chart => chart.destroy());
    this.charts = [];
    if (this.salesCanvas) {
      const values = this.data().salesDaily || [];
      this.charts.push(new Chart(this.salesCanvas.nativeElement, this.lineConfig(
        values.map(item => item.fecha),
        values.map(item => Number(item.total)),
        'Ventas diarias'
      )));
    }
    if (this.monthlyCanvas) {
      const values = this.data().salesMonthly || [];
      this.charts.push(new Chart(this.monthlyCanvas.nativeElement, this.lineConfig(
        values.map(item => item.periodo),
        values.map(item => Number(item.total)),
        'Ventas mensuales'
      )));
    }
    if (this.productsCanvas) {
      const values = this.data().topProducts || [];
      this.charts.push(new Chart(this.productsCanvas.nativeElement, {
        type: 'bar',
        data: {
          labels: values.map(item => item.nombre_producto),
          datasets: [{ label: 'Unidades', data: values.map(item => item.cantidad), backgroundColor: '#247B7B', borderRadius: 6 }],
        },
        options: this.commonOptions(),
      }));
    }
    if (this.paymentsCanvas) {
      const values = this.data().paymentMethods || [];
      this.charts.push(new Chart(this.paymentsCanvas.nativeElement, {
        type: 'doughnut',
        data: {
          labels: values.map(item => item.metodo_pago),
          datasets: [{ data: values.map(item => Number(item.total)), backgroundColor: ['#247B7B', '#24518A', '#C6A15B'] }],
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
      }));
    }
    if (this.tablesCanvas) {
      this.charts.push(new Chart(this.tablesCanvas.nativeElement, {
        type: 'pie',
        data: {
          labels: ['Disponibles', 'Ocupadas', 'Reservadas'],
          datasets: [{ data: [this.metric('mesas_disponibles'), this.metric('mesas_ocupadas'), this.metric('mesas_reservadas')], backgroundColor: ['#247B7B', '#24518A', '#C6A15B'] }],
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
      }));
    }
  }

  private lineConfig(labels: string[], values: number[], label: string): ChartConfiguration {
    const fallbackLabels = labels.length ? labels : ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    return {
      type: 'line',
      data: {
        labels: fallbackLabels,
        datasets: [{
          label,
          data: values.length ? values : Array(fallbackLabels.length).fill(0),
          borderColor: '#247B7B',
          backgroundColor: '#247B7B22',
          fill: true,
          tension: .35,
          pointBackgroundColor: '#123C40',
          pointRadius: 4,
        }],
      },
      options: this.commonOptions(true),
    };
  }

  private commonOptions(currency = false): NonNullable<ChartConfiguration['options']> {
    return {
      responsive: true,
      maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { display: false } },
        y: { beginAtZero: true, grid: { color: '#e9efed' }, ticks: currency ? { callback: value => `$${value}` } : undefined },
      },
    };
  }
}
