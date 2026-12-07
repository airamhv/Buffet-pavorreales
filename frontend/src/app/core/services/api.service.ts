import { Injectable } from '@angular/core';
import { ApiResponse } from '../models/entities';

@Injectable({ providedIn: 'root' })
export class ApiService {
  private readonly baseUrl = '/api';
  private csrfToken = '';

  async csrf(): Promise<void> {
    try {
      const response = await this.request<{ token: string }>('auth/csrf');
      this.csrfToken = response?.data?.token || '';
    } catch {
      this.csrfToken = '';
    }
  }

  list<T = Record<string, unknown>>(resource: string, query = ''): Promise<ApiResponse<T[]>> {
    return this.request<T[]>(`${resource}${query ? `?${query}` : ''}`);
  }

  detail<T = Record<string, unknown>>(resource: string, id: number | string): Promise<ApiResponse<T>> {
    return this.request<T>(`${resource}/${id}`);
  }

  create<T = Record<string, unknown>>(resource: string, body: unknown): Promise<ApiResponse<T>> {
    return this.request<T>(resource, 'POST', body);
  }

  update<T = Record<string, unknown>>(resource: string, id: number | string, body: unknown): Promise<ApiResponse<T>> {
    return this.request<T>(`${resource}/${id}`, 'PUT', body);
  }

  action<T = unknown>(resource: string, id: number | string, action: string, body: unknown = {}): Promise<ApiResponse<T>> {
    return this.request<T>(`${resource}/${id}/${action}`, 'PATCH', { ...(body as Record<string, unknown>), accion: action });
  }

  deactivate<T = unknown>(resource: string, id: number | string): Promise<ApiResponse<T>> {
    const field = resource === 'productos' ? 'disponibilidad' : 'estado';
    const value = resource === 'productos' ? 'No disponible' : 'Inactivo';
    if (resource === 'mesas') throw new Error('Las mesas no se pueden desactivar.');
    return this.request<T>(`${resource}/${id}`, 'PATCH', { [field]: value });
  }

  async request<T>(path: string, method = 'GET', body?: unknown): Promise<ApiResponse<T>> {
    const headers: Record<string, string> = { Accept: 'application/json' };
    if (body !== undefined) headers['Content-Type'] = 'application/json';
    if (!['GET', 'HEAD'].includes(method) && this.csrfToken) headers['X-CSRF-Token'] = this.csrfToken;

    const response = await fetch(`${this.baseUrl}/${path.replace(/^\/+/, '')}`, {
      method,
      headers,
      credentials: 'include',
      body: body === undefined ? undefined : JSON.stringify(body),
    });
    let payload: ApiResponse<T>;
    try {
      payload = await response.json();
    } catch {
      payload = { success: false, message: 'El servidor devolvió una respuesta inválida.', data: null as T };
    }
    if (!response.ok || payload.success === false) {
      const details = Object.values(payload.errors || {}).flat().join(' ');
      throw new Error(details || payload.message || `Error HTTP ${response.status}`);
    }
    return payload;
  }
}
