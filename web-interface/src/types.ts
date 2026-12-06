// ─── Shared TypeScript Interfaces ────────────────────────────────────────────
// Central type definitions used across services, composables, and components.

export interface Role {
  id: number
  name: string
  description?: string
  users_count?: number
}

export interface Department {
  id: number
  name: string
  description?: string
  users_count?: number
}

export interface Branch {
  id: number
  name: string
  address?: string
  users_count?: number
  created_at?: string
  updated_at?: string
}

export interface Permission {
  id: number
  name: string
  slug: string
  description?: string
  system?: string
}

export interface UserProfile {
  first_name: string
  middle_name?: string
  last_name: string
  role?: Role
  department?: Department
  branch?: Branch
}

export interface User {
  id: number
  email: string
  is_active: boolean
  is_password_changed?: boolean
  password_expired?: boolean
  profile?: UserProfile
}

export interface PasswordPolicy {
  min_length: number
  temp_password_expiry_hours: number
  max_password_age_days: number
  password_history_count: number
  change_cooldown_hours: number
  force_change_window_minutes: number
  updated_at?: string | null
  updated_by?: {
    id: number
    email: string
    name: string
  } | null
}

export interface PaginationMeta {
  current_page: number
  last_page: number
  total: number
}

export interface LoginCredentials {
  email: string
  password: string
}

export interface CreateUserPayload {
  first_name: string
  middle_name?: string
  last_name: string
  email: string
  role_id: string
  department_id: string
  branch_id?: string
}

export interface ResetPasswordPayload {
  token: string
  email: string
  password: string
  password_confirmation: string
}

export interface PermissionForm {
  id: number | null
  name: string
  slug: string
  description: string
}

export interface RoleForm {
  id: number | null
  name: string
  description: string
}

export interface DepartmentForm {
  id: number | null
  name: string
  description: string
}
