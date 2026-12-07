import { Component, inject, OnInit, computed, signal } from '@angular/core';
import { ActivatedRoute } from '@angular/router';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { AuthService } from '../../core/services/auth.service';
import { DetallePedido, Producto } from '../../core/models/entities';
import Swal from 'sweetalert2';

interface TransactionRow extends Record<string, unknown> { id_pedido?: number; id_compra?: number; estado?: string; total?: number; detalles?: DetallePedido[] }
type TransactionKind = 'pedidos' | 'compras';

@Component({
  selector: 'app-transaction-page',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule],
  templateUrl: './transaction-page.html',
  styleUrl: './transaction-page.css',
})
export class TransactionPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  kind: TransactionKind = 'pedidos';
  readonly isPurchase = signal(false);
  readonly loading = signal(true);
  readonly saving = signal(false);
  readonly editorOpen = signal(false);
  readonly transactions = signal<TransactionRow[]>([]);
  readonly products = signal<Producto[]>([]);
  readonly clients = signal<Record<string, unknown>[]>([]);
  readonly suppliers = signal<Record<string, unknown>[]>([]);
  readonly tables = signal<Record<string, unknown>[]>([]);
  readonly selectorSearch = signal<Record<string, string>>({});
  readonly cart = signal<DetallePedido[]>([]);
  readonly subtotal = computed(() => this.cart().reduce((sum, item) => sum + Number(item.subtotal), 0));
  readonly total = computed(() => Number(this.subtotal().toFixed(2)));

  readonly form = this.fb.nonNullable.group({
    id_cliente: [null as number | null],
    id_mesa: [null as number | null],
    id_proveedor: [null as number | null],
    id_producto: [null as number | null],
    cantidad: [1, [Validators.required, Validators.min(1)]],
    precio_unitario: [0, [Validators.required, Validators.min(0)]],
    fecha: [new Date().toISOString().slice(0, 10), Validators.required],
  });

  constructor(
    private route: ActivatedRoute,
    private api: ApiService,
    public auth: AuthService,
  ) {}

  async ngOnInit(): Promise<void> {
    this.kind = this.route.snapshot.data['kind'] as TransactionKind;
    this.isPurchase.set(this.kind === 'compras');
    await Promise.all([this.load(), this.loadCatalogs()]);
  }

  async load(): Promise<void> {
    this.loading.set(true);
    try {
      const response = await this.api.list<TransactionRow>(this.kind);
      const data = response.data as unknown;
      this.transactions.set(Array.isArray(data) ? data : ((data as { items?: TransactionRow[] })?.items || []));
    } catch (error) { this.showError(error); }
    finally { this.loading.set(false); }
  }

  private async loadCatalogs(): Promise<void> {
    const safe = async <T>(resource: string): Promise<T[]> => {
      try {
        const response = await this.api.list<T>(resource);
        const data = response.data as unknown;
        return Array.isArray(data) ? data : ((data as { items?: T[] }).items || []);
      } catch (error) { this.showError(error); return []; }
    };
    const [products, clients, tables, suppliers] = await Promise.all([
      safe<Producto>('productos'), safe<Record<string, unknown>>('clientes'),
      safe<Record<string, unknown>>('mesas'), this.isPurchase() ? safe<Record<string, unknown>>('proveedores') : Promise.resolve([]),
    ]);
    this.products.set(products);
    this.clients.set(clients);
    this.tables.set(tables);
    this.suppliers.set(suppliers);
  }

  openEditor(): void {
    this.cart.set([]);
    this.form.reset({ cantidad: 1, precio_unitario: 0, fecha: new Date().toISOString().slice(0, 10), id_cliente: null, id_mesa: null, id_proveedor: null, id_producto: null });
    this.editorOpen.set(true);
  }

  selectProduct(): void {
    const selected = this.products().find(product => product.id_producto === Number(this.form.controls.id_producto.value));
    this.form.controls.precio_unitario.setValue(Number(selected?.precio || 0));
  }

  addItem(): void {
    const values = this.form.getRawValue();
    const product = this.products().find(item => item.id_producto === Number(values.id_producto));
    if (!product || !Number.isInteger(values.cantidad) || values.cantidad <= 0 || values.precio_unitario < (this.isPurchase() ? .01 : 0)) {
      void Swal.fire({ icon: 'warning', title: 'Producto inválido', text: 'Seleccione un producto, cantidad y precio válidos.' });
      return;
    }
    const existing = this.cart().find(item => item.id_producto === product.id_producto);
    if (existing) {
      const updated = this.cart().map(item => item.id_producto === product.id_producto
        ? { ...item, cantidad: item.cantidad + values.cantidad, subtotal: (item.cantidad + values.cantidad) * values.precio_unitario, precio_unitario: values.precio_unitario }
        : item);
      this.cart.set(updated);
    } else {
      this.cart.update(items => [...items, { id_producto: product.id_producto, nombre_producto: product.nombre_producto, cantidad: values.cantidad, precio_unitario: values.precio_unitario, subtotal: values.cantidad * values.precio_unitario }]);
    }
    this.form.patchValue({ id_producto: null, cantidad: 1, precio_unitario: 0 });
  }

  updateQuantity(item: DetallePedido, delta: number): void {
    const quantity = Math.max(1, Number(item.cantidad) + delta);
    this.cart.update(items => items.map(current => current.id_producto === item.id_producto ? { ...current, cantidad: quantity, subtotal: quantity * Number(current.precio_unitario) } : current));
  }

  removeItem(id: number): void { this.cart.update(items => items.filter(item => item.id_producto !== id)); }
  setSelectorSearch(key: string, value: string): void {
    this.selectorSearch.update(searches => ({ ...searches, [key]: value }));
  }
  filteredRows(key: string, rows: Record<string, unknown>[], fields: string[]): Record<string, unknown>[] {
    const term = (this.selectorSearch()[key] || '').trim().toLocaleLowerCase('es-MX');
    return term
      ? rows.filter(row => fields.some(field => String(row[field] || '').toLocaleLowerCase('es-MX').includes(term)))
      : rows;
  }
  clientRows(): Record<string, unknown>[] {
    return this.filteredRows('cliente', this.clients().filter(row => row['estado'] === 'Activo'), ['nombre', 'apellido_paterno', 'apellido_materno', 'correo', 'telefono']);
  }
  tableRows(): Record<string, unknown>[] {
    return this.filteredRows('mesa', this.tables(), ['numero_mesa', 'estado']);
  }
  supplierRows(): Record<string, unknown>[] {
    return this.filteredRows('proveedor', this.suppliers(), ['nombre_proveedor', 'telefono', 'correo'])
      .filter(row => row['estado'] === 'Activo');
  }
  productRows(): Producto[] {
    const term = (this.selectorSearch()['producto'] || '').trim().toLocaleLowerCase('es-MX');
    return this.products().filter(product =>
      (!term || `${product.nombre_producto} ${product.nombre_categoria || ''}`.toLocaleLowerCase('es-MX').includes(term)) &&
      (this.isPurchase() || product.disponibilidad === 'Disponible')
    );
  }
  clientLabel(row: Record<string, unknown>): string {
    return [row['nombre'], row['apellido_paterno'], row['apellido_materno']]
      .filter(Boolean).join(' ') + ' · ' + (row['correo'] || row['telefono'] || 'Sin contacto');
  }

  async save(): Promise<void> {
    const values = this.form.getRawValue();
    if (!this.cart().length || (!this.isPurchase() && !values.id_mesa) || (this.isPurchase() && (!values.id_proveedor || !values.fecha))) {
      void Swal.fire({ icon: 'warning', title: 'Complete el documento', text: this.isPurchase() ? 'Seleccione fecha, proveedor y agregue productos.' : 'Seleccione una mesa y agregue productos.' });
      return;
    }
    this.saving.set(true);
    try {
      const body = {
        ...(this.isPurchase()
          ? { id_proveedor: values.id_proveedor, fecha: values.fecha }
          : { id_cliente: values.id_cliente, id_mesa: values.id_mesa }),
        detalles: this.cart().map(item => this.isPurchase()
          ? { id_producto: item.id_producto, cantidad: item.cantidad, costo_unitario: item.precio_unitario }
          : { id_producto: item.id_producto, cantidad: item.cantidad }),
      };
      await this.api.create(this.kind, body);
      this.editorOpen.set(false);
      await this.load();
      await Swal.fire({ icon: 'success', title: `${this.isPurchase() ? 'Compra' : 'Pedido'} registrado`, timer: 1400, showConfirmButton: false });
    } catch (error) { this.showError(error); }
    finally { this.saving.set(false); }
  }

  async action(row: TransactionRow, action: string): Promise<void> {
    const labels: Record<string, string> = { completar: 'Completar', preparar: 'Preparar', listo: 'Marcar como listo', entregar: 'Entregar', cancelar: 'Cancelar' };
    const answer = await Swal.fire({ icon: action === 'cancelar' ? 'warning' : 'question', title: `${labels[action]} documento`, showCancelButton: true });
    if (!answer.isConfirmed) return;
    try {
      await this.api.action(this.kind, this.id(row), action);
      await this.load();
    } catch (error) { this.showError(error); }
  }

  async detail(row: TransactionRow): Promise<void> {
    try {
      const response = await this.api.detail<TransactionRow>(this.kind, this.id(row));
      const document = response.data;
      const details = document.detalles || [];
      await Swal.fire({
        title: `${this.isPurchase() ? 'Compra' : 'Pedido'} #${this.id(row)}`,
        html: details.length ? `<div class="text-start">${details.map(item => `<div class="d-flex justify-content-between border-bottom py-2"><span>${item.cantidad} × ${this.escape(item.nombre_producto || `Producto ${item.id_producto}`)}</span><strong>${this.money(item.subtotal)}</strong></div>`).join('')}</div><h5 class="mt-3 text-end">Total: ${this.money(Number(document.total || row.total || 0))}</h5>` : '<p>El backend no devolvió detalles para este documento.</p>',
        width: 600,
      });
    } catch (error) { this.showError(error); }
  }

  id(row: TransactionRow): number { return Number(this.isPurchase() ? row.id_compra : row.id_pedido); }
  money(value: unknown): string { return Number(value || 0).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' }); }
  nextAction(row: TransactionRow): string | null {
    if (this.isPurchase()) return row['estado'] === 'Pendiente' ? 'completar' : null;
    const actions: Record<string, string> = { Pendiente: 'preparar', 'En preparación': 'listo', Listo: 'entregar' };
    return actions[String(row['estado'])] || null;
  }
  actionLabel(action: string): string {
    return { completar: 'Completar', preparar: 'Preparar', listo: 'Marcar listo', entregar: 'Entregar' }[action] || action;
  }
  canCancel(row: TransactionRow): boolean {
    return this.isPurchase() ? row['estado'] === 'Pendiente' : row['estado'] === 'Pendiente';
  }
  escape(value: string): string { return value.replace(/[&<>"']/g, char => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[char]!)); }
  private showError(error: unknown): void { void Swal.fire({ icon: 'error', title: 'Ocurrió un error', text: error instanceof Error ? error.message : 'No fue posible completar la operación.' }); }
}
