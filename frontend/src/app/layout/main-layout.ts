import { Component, computed, signal } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { CommonModule } from '@angular/common';
import { AuthService } from '../core/services/auth.service';
import Swal from 'sweetalert2';

interface MenuItem { label: string; icon: string; route: string; roles: string[]; group: string }

@Component({
  selector: 'app-main-layout',
  standalone: true,
  imports: [CommonModule, RouterOutlet, RouterLink, RouterLinkActive],
  templateUrl: './main-layout.html',
  styleUrl: './main-layout.css',
})
export class MainLayout {
  readonly open = signal(false);
  readonly items: MenuItem[] = [
    { label: 'Inicio', icon: 'bi-speedometer2', route: '/dashboard', roles: [], group: 'Inicio' },
    { label: 'Usuarios', icon: 'bi-person-lock', route: '/usuarios', roles: ['Administrador'], group: 'Administración' },
    { label: 'Empleados', icon: 'bi-person-badge', route: '/empleados', roles: ['Administrador'], group: 'Administración' },
    { label: 'Clientes', icon: 'bi-people', route: '/clientes', roles: [], group: 'Restaurante' },
    { label: 'Mesas', icon: 'bi-grid-3x3', route: '/mesas', roles: [], group: 'Restaurante' },
    { label: 'Categorías', icon: 'bi-tags', route: '/categorias', roles: [], group: 'Restaurante' },
    { label: 'Productos', icon: 'bi-egg-fried', route: '/productos', roles: [], group: 'Restaurante' },
    { label: 'Reservaciones', icon: 'bi-calendar-check', route: '/reservaciones', roles: [], group: 'Operaciones' },
    { label: 'Pedidos', icon: 'bi-receipt', route: '/pedidos', roles: [], group: 'Operaciones' },
    { label: 'Ventas', icon: 'bi-cash-coin', route: '/ventas', roles: [], group: 'Operaciones' },
    { label: 'Pagos', icon: 'bi-credit-card', route: '/pagos', roles: [], group: 'Operaciones' },
    { label: 'Inventario', icon: 'bi-box-seam', route: '/inventario', roles: [], group: 'Almacén' },
    { label: 'Movimientos', icon: 'bi-arrow-left-right', route: '/movimientos-inventario', roles: ['Administrador'], group: 'Almacén' },
    { label: 'Proveedores', icon: 'bi-truck', route: '/proveedores', roles: ['Administrador'], group: 'Almacén' },
    { label: 'Compras', icon: 'bi-bag-check', route: '/compras', roles: ['Administrador'], group: 'Almacén' },
    { label: 'Reportes', icon: 'bi-graph-up-arrow', route: '/reportes', roles: ['Administrador', 'Empleado'], group: 'Reportes' },
  ];
  readonly visibleItems = computed(() => this.items.filter(item => this.auth.hasRole(item.roles)));
  readonly groups = ['Inicio', 'Administración', 'Restaurante', 'Operaciones', 'Almacén', 'Reportes'];
  itemsFor(group: string): MenuItem[] { return this.visibleItems().filter(item => item.group === group); }

  constructor(public auth: AuthService) {}

  async logout(): Promise<void> {
    const result = await Swal.fire({ title: '¿Cerrar sesión?', icon: 'question', showCancelButton: true, confirmButtonText: 'Sí, salir', cancelButtonText: 'Cancelar' });
    if (result.isConfirmed) await this.auth.logout();
  }
}
