import { Component, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { AuthService } from '../../core/services/auth.service';
import Swal from 'sweetalert2';

@Component({
  selector: 'app-login-page',
  standalone: true,
  imports: [CommonModule, ReactiveFormsModule],
  templateUrl: './login-page.html',
  styleUrl: './login-page.css',
})
export class LoginPage {
  private readonly fb = inject(FormBuilder);
  readonly loading = signal(false);
  readonly form = this.fb.nonNullable.group({
    usuario: ['', [Validators.required, Validators.minLength(3), Validators.maxLength(50)]],
    contrasena: ['', [Validators.required, Validators.minLength(6)]],
  });

  constructor(private auth: AuthService) {}

  async submit(): Promise<void> {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.loading.set(true);
    try {
      const value = this.form.getRawValue();
      await this.auth.login(value.usuario.trim(), value.contrasena);
    } catch (error) {
      await Swal.fire({ icon: 'error', title: 'No fue posible iniciar sesión', text: this.message(error) });
    } finally {
      this.loading.set(false);
    }
  }

  message(error: unknown): string {
    return error instanceof Error ? error.message : 'Verifique sus credenciales.';
  }
}
