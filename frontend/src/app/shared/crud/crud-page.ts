import { Component, computed, inject, OnInit, signal } from '@angular/core';
import { ActivatedRoute } from '@angular/router';
import { CommonModule } from '@angular/common';
import { FormBuilder, FormGroup, ReactiveFormsModule } from '@angular/forms';
import { ApiService } from '../../core/services/api.service';
import { CrudConfig, CrudField, fieldValidators } from './crud-config';
import Swal from 'sweetalert2';
import { AuthService } from '../../core/services/auth.service';

@Component({
  selector: 'app-crud-page',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule],
  templateUrl: './crud-page.html',
  styleUrl: './crud-page.css',
})
export class CrudPage implements OnInit {
  private readonly fb = inject(FormBuilder);
  config!: CrudConfig;
  form: FormGroup = this.fb.group({});
  readonly rows = signal<Record<string, unknown>[]>([]);
  readonly loading = signal(true);
  readonly saving = signal(false);
  readonly editorOpen = signal(false);
  readonly editing = signal<Record<string, unknown> | null>(null);
  readonly search = signal('');
  readonly catalogRows = signal<Record<string, Record<string, unknown>[]>>({});
  readonly lookupSearch = signal<Record<string, string>>({});
  readonly page = signal(1);
  readonly pageSize = 10;
  readonly filtered = computed(() => {
    const term = this.search().trim().toLowerCase();
    const list = term ? this.rows().filter(row => JSON.stringify(row).toLowerCase().includes(term)) : this.rows();
    const start = (this.page() - 1) * this.pageSize;
    return list.slice(start, start + this.pageSize);
  });
  readonly resultCount = computed(() => {
    const term = this.search().trim().toLowerCase();
    return term ? this.rows().filter(row => JSON.stringify(row).toLowerCase().includes(term)).length : this.rows().length;
  });
  readonly totalPages = computed(() => Math.max(1, Math.ceil(this.resultCount() / this.pageSize)));

  readonly canWrite = computed(() => !this.config?.writeRoles?.length || this.auth.hasRole(this.config.writeRoles));
  constructor(private route: ActivatedRoute, private api: ApiService, public auth: AuthService) {}

  async ngOnInit(): Promise<void> {
    this.config = this.route.snapshot.data['config'] as CrudConfig;
    this.buildForm();
    await Promise.all([this.load(), this.loadLookups()]);
  }

  buildForm(): void {
    const controls: Record<string, unknown> = {};
    for (const field of this.config.fields.filter(item => item.form !== false)) controls[field.name] = [null, fieldValidators(field)];
    this.form = this.fb.group(controls);
  }

  async load(): Promise<void> {
    this.loading.set(true);
    try {
      const response = await this.api.list<Record<string, unknown>>(this.config.resource);
      const data = response.data as unknown;
      this.rows.set(Array.isArray(data) ? data : ((data as { items?: unknown[] })?.items || []) as Record<string, unknown>[]);
    } catch (error) {
      this.toastError(error);
    } finally {
      this.loading.set(false);
    }
  }

  private async loadLookups(): Promise<void> {
    const resources = [...new Set(this.config.fields.map(field => field.lookup?.resource).filter(Boolean))] as string[];
    const entries = await Promise.all(resources.map(async resource => {
      try {
        const response = await this.api.list<Record<string, unknown>>(resource);
        return [resource, Array.isArray(response.data) ? response.data : []] as const;
      } catch (error) {
        this.toastError(error);
        return [resource, []] as const;
      }
    }));
    this.catalogRows.set(Object.fromEntries(entries));
  }

  openCreate(): void {
    if (!this.canWrite() || this.config.allowCreate === false) return;
    this.editing.set(null);
    this.form.reset();
    for (const field of this.config.fields) this.form.get(field.name)?.enable();
    this.editorOpen.set(true);
  }

  openEdit(row: Record<string, unknown>): void {
    if (!this.canWrite() || this.config.allowEdit === false) return;
    this.editing.set(row);
    const values: Record<string, unknown> = {};
    for (const field of this.config.fields) {
      if (field.createOnly) continue;
      const value = field.name === 'fecha_hora'
        ? `${String(row['fecha'] || '')}T${String(row['hora'] || '').slice(0, 5)}`
        : row[field.name];
      values[field.name] = field.type === 'datetime-local' && typeof value === 'string' ? value.substring(0, 16) : value ?? '';
    }
    this.form.reset(values);
    for (const field of this.config.fields) {
      if (field.createOnly || field.editable === false) this.form.get(field.name)?.disable();
      else this.form.get(field.name)?.enable();
    }
    this.editorOpen.set(true);
  }

  closeEditor(): void {
    if (this.saving()) return;
    this.editorOpen.set(false);
    this.form.reset();
  }

  async save(): Promise<void> {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.saving.set(true);
    try {
      const payload = this.cleanPayload(this.form.getRawValue());
      const current = this.editing();
      if (current) {
        await this.api.update(this.config.resource, current[this.config.idField] as number, payload);
      } else {
        await this.api.create(this.config.resource, payload);
      }
      this.editorOpen.set(false);
      await Swal.fire({ icon: 'success', title: current ? 'Registro actualizado' : 'Registro creado', timer: 1400, showConfirmButton: false });
      await this.load();
    } catch (error) {
      this.toastError(error);
    } finally {
      this.saving.set(false);
    }
  }

  private cleanPayload(value: Record<string, unknown>): Record<string, unknown> {
    for (const field of this.config.fields) {
      if (field.createOnly && this.editing()) delete value[field.name];
      if (value[field.name] === '' && !field.required) delete value[field.name];
    }
    if (this.config.resource === 'reservaciones' && typeof value['fecha_hora'] === 'string') {
      const [fecha, hora] = value['fecha_hora'].split('T');
      value['fecha'] = fecha;
      value['hora'] = `${hora}:00`;
      delete value['fecha_hora'];
    }
    return value;
  }

  async remove(row: Record<string, unknown>): Promise<void> {
    const result = await Swal.fire({ icon: 'warning', title: '¿Desactivar registro?', text: 'Podrá administrarlo nuevamente si el backend lo permite.', showCancelButton: true, confirmButtonText: 'Sí, desactivar', cancelButtonText: 'Cancelar' });
    if (!result.isConfirmed) return;
    try {
      await this.api.deactivate(this.config.resource, row[this.config.idField] as number);
      await this.load();
      await Swal.fire({ icon: 'success', title: 'Registro desactivado', timer: 1200, showConfirmButton: false });
    } catch (error) { this.toastError(error); }
  }

  async runAction(row: Record<string, unknown>, action: { action: string; label: string; confirm?: string }): Promise<void> {
    let body: Record<string, unknown> = {};
    if (action.action === 'cambiar_metodo') {
      const selection = await Swal.fire({
        title: 'Cambiar método de pago',
        input: 'select',
        inputOptions: { Efectivo: 'Efectivo', Tarjeta: 'Tarjeta', Transferencia: 'Transferencia' },
        inputValue: String(row['metodo_pago'] || ''),
        showCancelButton: true,
        inputValidator: value => value ? null : 'Seleccione un método de pago.',
      });
      if (!selection.isConfirmed) return;
      body = { metodo_pago: selection.value };
    }
    if (action.confirm) {
      const result = await Swal.fire({ icon: 'question', title: action.label, text: action.confirm, showCancelButton: true });
      if (!result.isConfirmed) return;
    }
    try {
      await this.api.action(this.config.resource, row[this.config.idField] as number, action.action, body);
      await this.load();
      await Swal.fire({ icon: 'success', title: 'Acción completada', timer: 1200, showConfirmButton: false });
    } catch (error) { this.toastError(error); }
  }

  async toggleClient(row: Record<string, unknown>): Promise<void> {
    const state = row['estado'] === 'Activo' ? 'Inactivo' : 'Activo';
    const answer = await Swal.fire({ icon: 'question', title: state === 'Activo' ? '¿Habilitar cliente?' : '¿Inhabilitar cliente?', showCancelButton: true });
    if (!answer.isConfirmed) return;
    try {
      await this.api.request(`clientes/${row[this.config.idField]}`, 'PATCH', { estado: state });
      await this.load();
    } catch (error) { this.toastError(error); }
  }

  setSearch(value: string): void { this.search.set(value); this.page.set(1); }
  changePage(delta: number): void { this.page.set(Math.min(this.totalPages(), Math.max(1, this.page() + delta))); }
  tableFields() { return this.config.fields.filter(field => field.showInTable !== false); }
  formFields() { return this.config.fields.filter(field => field.form !== false); }
  lookupOptions(field: CrudField): Array<{ value: string | number; label: string }> {
    if (!field.lookup) return field.options || [];
    const rows = this.catalogRows()[field.lookup.resource] || [];
    const term = (this.lookupSearch()[field.name] || '').trim().toLocaleLowerCase('es-MX');
    return rows
      .filter(row => !field.lookup?.filter || field.lookup.filter(row) ||
        (this.editing() !== null && String(row[field.lookup.valueKey]) === String(this.editing()?.[field.name])))
      .map(row => ({ value: row[field.lookup!.valueKey] as string | number, label: field.lookup!.label(row) }))
      .filter(option => !term || option.label.toLocaleLowerCase('es-MX').includes(term));
  }
  setLookupSearch(field: CrudField, value: string): void {
    this.lookupSearch.update(searches => ({ ...searches, [field.name]: value }));
  }
  visibleActions() { return (this.config.actions || []).filter(action => !action.roles?.length || this.auth.hasRole(action.roles)); }
  getField(name: string) { return this.form.get(name); }

  display(row: Record<string, unknown>, field: { name: string; format?: string; options?: Array<{value: string | number; label: string}> }): string {
    const raw = field.name === 'fecha_hora'
      ? `${String(row['fecha'] || '')} ${String(row['hora'] || '')}`.trim()
      : row[field.name];
    if (raw === null || raw === undefined || raw === '') return '—';
    const option = field.options?.find(item => String(item.value) === String(raw));
    if (option) return option.label;
    if (field.name === 'numero_mesa') {
      const capacity = row['capacidad'] ? ` · ${row['capacidad']} personas` : '';
      const state = row['estado_mesa'] ? ` · ${row['estado_mesa']}` : '';
      return `Mesa ${raw}${capacity}${state}`;
    }
    if (field.format === 'currency') return Number(raw).toLocaleString('es-MX', { style: 'currency', currency: 'MXN' });
    if (field.format === 'date' && raw) {
      const date = new Date(String(raw));
      return Number.isNaN(date.getTime()) ? String(raw) : date.toLocaleDateString('es-MX', { dateStyle: 'medium' });
    }
    return String(raw);
  }

  badgeClass(value: unknown): string {
    const status = String(value).toLowerCase();
    return /activo|pagad|complet|confirm|disponible|recib/.test(status) ? 'badge-success'
      : /cancel|inactiv|vencid|agotad/.test(status) ? 'badge-danger' : 'badge-warning';
  }

  private toastError(error: unknown): void {
    void Swal.fire({ icon: 'error', title: 'Ocurrió un error', text: error instanceof Error ? error.message : 'No fue posible completar la operación.' });
  }
}
