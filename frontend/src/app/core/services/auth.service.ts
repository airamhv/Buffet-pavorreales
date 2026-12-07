import { Injectable, signal, computed } from '@angular/core';
import { Router } from '@angular/router';
import { ApiService } from './api.service';
import { Usuario } from '../models/entities';

@Injectable({ providedIn: 'root' })
export class AuthService {
  readonly user = signal<Usuario | null>(null);
  readonly role = computed(() => this.user()?.tipo_usuario || '');
  private initialized = false;

  constructor(private api: ApiService, private router: Router) {}

  async initialize(): Promise<void> {
    if (this.initialized) return;
    this.initialized = true;
    await this.loadCurrentUser();
  }

  async loadCurrentUser(): Promise<Usuario | null> {
    try {
      const response = await this.api.request<Usuario>('auth/me');
      this.user.set(response.data);
      if (response.data) await this.api.csrf();
    } catch {
      this.user.set(null);
    }
    return this.user();
  }

  async login(usuario: string, contrasena: string): Promise<void> {
    await this.api.csrf();
    const response = await this.api.request<Usuario>('auth/login', 'POST', { usuario, contrasena });
    this.user.set(response.data);
    await this.api.csrf();
    await this.router.navigateByUrl('/dashboard');
  }

  async logout(): Promise<void> {
    await this.api.request('auth/logout', 'POST', {}).catch(() => undefined);
    this.user.set(null);
    this.initialized = false;
    await this.router.navigateByUrl('/login');
  }

  hasRole(roles?: readonly string[]): boolean {
    if (!roles?.length) return true;
    return roles.some(required => required === this.role());
  }
}
