import { AfterViewInit, Component, ElementRef, inject, OnDestroy, ViewChild, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Chart, registerables } from 'chart.js';
import { ApiService } from '../../core/services/api.service';
import Swal from 'sweetalert2';
import * as XLSX from 'xlsx';
import jsPDF from 'jspdf';
import autoTable from 'jspdf-autotable';
import { AuthService } from '../../core/services/auth.service';

Chart.register(...registerables);
type ReportRow = Record<string, string | number>;

@Component({
  selector: 'app-reports-page',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule],
  templateUrl: './reports-page.html',
  styleUrl: './reports-page.css',
})
export class ReportsPage implements AfterViewInit, OnDestroy {
  private readonly fb = inject(FormBuilder);
  @ViewChild('reportChart') chartCanvas?: ElementRef<HTMLCanvasElement>;
  readonly loading = signal(false);
  readonly rows = signal<ReportRow[]>([]);
  readonly chart = signal<Chart | undefined>(undefined);
  readonly total = signal(0);
  readonly count = signal(0);
  readonly categories = signal<Record<string, unknown>[]>([]);
  readonly categorySearch = signal('');
  readonly form = this.fb.nonNullable.group({
    tipo: ['ventas', Validators.required],
    fecha_inicio: [this.isoDaysAgo(30), Validators.required],
    fecha_fin: [this.todayIso(), Validators.required],
    estado: [''],
    categoria: [null as number | null],
    metodo_pago: [''],
  });
  readonly adminTypes = ['compras', 'movimientos'];
  readonly operationalTypes = ['ventas', 'pedidos', 'productos', 'clientes', 'inventario', 'pagos', 'reservaciones'];

  constructor(private api: ApiService, public auth: AuthService) {
    if (!this.availableTypes().includes(this.form.controls.tipo.value)) this.form.controls.tipo.setValue(this.availableTypes()[0]);
  }
  ngAfterViewInit(): void {
    void this.loadCategories();
    void this.generate();
  }
  ngOnDestroy(): void { this.chart()?.destroy(); }

  private async loadCategories(): Promise<void> {
    try {
      const response = await this.api.list<Record<string, unknown>>('categorias');
      this.categories.set(response.data.filter(category => category['estado'] === 'Activo'));
    } catch (error) {
      void Swal.fire({ icon: 'error', title: 'Catálogo no disponible', text: error instanceof Error ? error.message : 'No fue posible cargar las categorías.' });
    }
  }

  filteredCategories(): Record<string, unknown>[] {
    const term = this.categorySearch().trim().toLocaleLowerCase('es-MX');
    return term
      ? this.categories().filter(category => String(category['nombre_categoria'] || '').toLocaleLowerCase('es-MX').includes(term))
      : this.categories();
  }

  async generate(): Promise<void> {
    if (this.form.invalid || this.form.controls.fecha_inicio.value > this.form.controls.fecha_fin.value) {
      this.form.markAllAsTouched();
      void Swal.fire({ icon: 'warning', title: 'Rango inválido', text: 'Seleccione un rango de fechas correcto.' });
      return;
    }
    this.loading.set(true);
    try {
      const values = this.form.getRawValue();
      const query = new URLSearchParams({ desde: values.fecha_inicio, hasta: values.fecha_fin });
      if (['ventas', 'pedidos', 'pagos', 'reservaciones', 'compras'].includes(values.tipo) && values.estado) query.set('estado', values.estado);
      if (['productos', 'inventario'].includes(values.tipo) && values.categoria) query.set('categoria', String(values.categoria));
      if (values.tipo === 'pagos' && values.metodo_pago) query.set('metodo_pago', values.metodo_pago);
      const response = await this.api.request<{ filas: ReportRow[]; total: number; etiqueta_total: string }>(`reportes/${values.tipo}?${query}`);
      const rows = Array.isArray(response.data?.filas) ? response.data.filas : [];
      this.rows.set(rows);
      this.count.set(rows.length);
      this.total.set(Number(response.data?.total || 0));
      setTimeout(() => this.renderChart());
    } catch (error) {
      this.rows.set([]);
      void Swal.fire({ icon: 'error', title: 'No fue posible generar el reporte', text: error instanceof Error ? error.message : 'Revise los filtros e intente nuevamente.' });
    } finally { this.loading.set(false); }
  }

  columns(): string[] {
    const first = this.rows()[0];
    return first ? Object.keys(first).filter(key => !key.toLowerCase().includes('password') && !key.toLowerCase().includes('contrasena')) : [];
  }
  availableTypes(): string[] {
    return this.auth.role() === 'Administrador' ? [...this.operationalTypes, ...this.adminTypes] : this.operationalTypes;
  }

  label(value: string): string {
    const labels: Record<string, string> = {
      venta: 'Folio de venta',
      pedido: 'Folio de pedido',
      compra: 'Folio de compra',
      reservacion: 'Folio de reservación',
      numero_mesa: 'Mesa',
      nombre_producto: 'Producto',
      nombre_categoria: 'Categoría',
      nombre_proveedor: 'Proveedor',
      tipo_movimiento: 'Movimiento',
      cantidad_actual: 'Existencia',
      stock_minimo: 'Stock mínimo',
    };
    return labels[value] || value.replaceAll('_', ' ').replace(/\b\w/g, letter => letter.toUpperCase());
  }
  display(value: string | number, key = ''): string {
    if (key === 'numero_mesa' && value !== '' && value !== null && value !== undefined) return `Mesa ${value}`;
    return typeof value === 'number' && Number.isFinite(value)
      ? value.toLocaleString('es-MX', { maximumFractionDigits: 2 })
      : String(value ?? '—');
  }

  exportExcel(): void {
    if (!this.rows().length) return this.noData();
    const exportRows = this.rows().map(row => Object.fromEntries(
      this.columns().map(column => [this.label(column), this.display(row[column], column)])
    ));
    const sheet = XLSX.utils.json_to_sheet(exportRows);
    const book = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(book, sheet, this.form.controls.tipo.value);
    const bytes = XLSX.write(book, { bookType: 'xlsx', type: 'array' });
    this.downloadReport(new Blob([bytes], {
      type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    }), 'xlsx');
  }

  print(): void {
    if (!this.rows().length) return this.noData();
    window.print();
  }

  exportPdf(): void {
    if (!this.rows().length) return this.noData();
    const columns = this.columns();
    const doc = new jsPDF({ orientation: columns.length > 6 ? 'landscape' : 'portrait' });
    doc.setFontSize(17);
    doc.setTextColor(7, 78, 72);
    doc.text(`Buffet Los Pavorreales · ${this.label(this.form.controls.tipo.value)}`, 14, 18);
    doc.setFontSize(9);
    doc.setTextColor(100);
    doc.text(`Periodo: ${this.form.controls.fecha_inicio.value} a ${this.form.controls.fecha_fin.value}`, 14, 25);
    autoTable(doc, { head: [columns.map(this.label)], body: this.rows().map(row => columns.map(key => this.display(row[key], key))), startY: 31, headStyles: { fillColor: [10, 133, 112] }, styles: { fontSize: 7 } });
    this.downloadReport(doc.output('blob'), 'pdf');
  }

  private downloadReport(file: Blob, extension: 'xlsx' | 'pdf'): void {
    const url = URL.createObjectURL(file);
    const link = document.createElement('a');
    link.href = url;
    link.download = `reporte-${this.form.controls.tipo.value}-${this.todayIso()}.${extension}`;
    document.body.append(link);
    link.click();
    link.remove();
    window.setTimeout(() => URL.revokeObjectURL(url), 1000);
  }

  private renderChart(): void {
    this.chart()?.destroy();
    if (!this.chartCanvas || !this.rows().length) return;
    const rows = this.rows().slice(0, 12);
    const labelKey = this.guessLabelKey(rows[0]);
    const valueKey = this.guessValueKey(rows[0]);
    this.chart.set(new Chart(this.chartCanvas.nativeElement, {
      type: 'bar',
      data: {
        labels: rows.map(row => String(row[labelKey] ?? 'Registro')),
        datasets: [{ label: this.label(valueKey), data: rows.map(row => Number(row[valueKey] ?? 0)), backgroundColor: '#159c83', borderRadius: 6, maxBarThickness: 38 }],
      },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { grid: { display: false } }, y: { beginAtZero: true, grid: { color: '#e9efed' } } } },
    }));
  }

  private guessLabelKey(row: ReportRow): string { return Object.keys(row).find(key => /fecha|nombre|categoria|producto|mes/i.test(key)) || Object.keys(row)[0]; }
  private guessValueKey(row: ReportRow): string { return Object.keys(row).find(key => /total|monto|cantidad|importe/i.test(key)) || Object.keys(row).find(key => typeof row[key] === 'number') || Object.keys(row)[0]; }
  private noData(): void { void Swal.fire({ icon: 'info', title: 'Sin información', text: 'Genere primero un reporte con resultados.' }); }
  private todayIso(): string { return new Date().toISOString().slice(0, 10); }
  private isoDaysAgo(days: number): string { const date = new Date(); date.setDate(date.getDate() - days); return date.toISOString().slice(0, 10); }
}
