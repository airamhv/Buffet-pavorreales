import { Validators, ValidatorFn } from '@angular/forms';

export interface CrudField {
  name: string;
  label: string;
  type?: 'text' | 'email' | 'number' | 'date' | 'datetime-local' | 'textarea' | 'select' | 'password';
  required?: boolean;
  min?: number;
  max?: number;
  step?: number;
  options?: Array<{ value: string | number; label: string }>;
  lookup?: {
    resource: string;
    valueKey: string;
    label: (row: Record<string, unknown>) => string;
    filter?: (row: Record<string, unknown>) => boolean;
  };
  placeholder?: string;
  showInTable?: boolean;
  format?: 'currency' | 'date' | 'badge';
  fullWidth?: boolean;
  createOnly?: boolean;
  editable?: boolean;
  form?: boolean;
}

export interface CrudAction {
  label: string;
  icon: string;
  action: string;
  class?: string;
  confirm?: string;
  roles?: string[];
}

export interface CrudConfig {
  resource: string;
  title: string;
  subtitle: string;
  icon: string;
  idField: string;
  fields: CrudField[];
  actions?: CrudAction[];
  canDelete?: boolean;
  createLabel?: string;
  writeRoles?: string[];
  allowEdit?: boolean;
  allowCreate?: boolean;
}

export function fieldValidators(field: CrudField): ValidatorFn[] {
  const validators: ValidatorFn[] = [];
  if (field.required) validators.push(Validators.required);
  if (field.type === 'email') validators.push(Validators.email);
  if (field.min !== undefined) validators.push(Validators.min(field.min));
  if (field.max !== undefined) validators.push(Validators.max(field.max));
  if (field.type === 'text' || field.type === 'textarea') validators.push(Validators.maxLength(255));
  if (field.type === 'password') validators.push(Validators.minLength(8));
  return validators;
}
