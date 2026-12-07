import { Routes } from '@angular/router';
import { authGuard, guestGuard } from './core/guards/auth.guard';
import { roleGuard } from './core/guards/role.guard';
import { MainLayout } from './layout/main-layout';
import { LoginPage } from './pages/login/login-page';
import { DashboardPage } from './pages/dashboard/dashboard-page';
import { CrudPage } from './shared/crud/crud-page';
import { TransactionPage } from './pages/transactions/transaction-page';
import { ReportsPage } from './pages/reports/reports-page';
import { resourceConfigs } from './shared/crud/resource-configs';

const crud = (name: keyof typeof resourceConfigs, roles: string[] = []) => ({
  path: name,
  component: CrudPage,
  canActivate: roles.length ? [roleGuard] : [],
  data: { config: resourceConfigs[name], roles },
});

export const routes: Routes = [
  { path: 'login', component: LoginPage, canActivate: [guestGuard], title: 'Iniciar sesión' },
  {
    path: '',
    component: MainLayout,
    canActivate: [authGuard],
    children: [
      { path: 'dashboard', component: DashboardPage, title: 'Dashboard' },
      crud('usuarios', ['Administrador']),
      crud('empleados', ['Administrador']),
      crud('clientes'),
      crud('mesas'),
      crud('categorias'),
      crud('productos'),
      crud('reservaciones'),
      { path: 'pedidos', component: TransactionPage, data: { kind: 'pedidos' }, title: 'Pedidos' },
      crud('ventas'),
      crud('pagos'),
      crud('inventario'),
      crud('movimientos-inventario', ['Administrador']),
      crud('proveedores', ['Administrador']),
      { path: 'compras', component: TransactionPage, canActivate: [roleGuard], data: { kind: 'compras', roles: ['Administrador'] }, title: 'Compras' },
      { path: 'reportes', component: ReportsPage, canActivate: [roleGuard], data: { roles: ['Administrador', 'Empleado'] }, title: 'Reportes' },
      { path: '', pathMatch: 'full', redirectTo: 'dashboard' },
    ],
  },
  { path: '**', redirectTo: 'dashboard' },
];
