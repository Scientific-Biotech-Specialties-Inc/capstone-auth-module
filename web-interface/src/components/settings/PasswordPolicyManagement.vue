<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { authService } from '@/services/authService'
import { useToast } from '@/composables/useToast'
import { Clock, History, KeyRound, Loader2, RotateCcw, Save, ShieldCheck } from 'lucide-vue-next'
import ErrorScreen from '../common/ErrorScreen.vue'
import type { PasswordPolicy } from '@/types'

const { addToast } = useToast()

const isLoading = ref(true)
const isSaving = ref(false)
const loadError = ref<number | null>(null)
const fieldErrors = ref<Record<string, string[]>>({})
const lastUpdatedText = ref('')

const form = reactive({
  max_password_age_days: 90,
  password_history_count: 5,
  temp_password_expiry_hours: 48,
  change_cooldown_hours: 24,
  min_length: 12,
  force_change_window_minutes: 15,
})

function applyPolicy(policy: PasswordPolicy) {
  form.max_password_age_days = policy.max_password_age_days
  form.password_history_count = policy.password_history_count
  form.temp_password_expiry_hours = policy.temp_password_expiry_hours
  form.change_cooldown_hours = policy.change_cooldown_hours
  form.min_length = policy.min_length
  form.force_change_window_minutes = policy.force_change_window_minutes

  if (policy.updated_at) {
    const formatted = new Date(policy.updated_at).toLocaleString()
    lastUpdatedText.value = policy.updated_by?.name
      ? `Last updated ${formatted} by ${policy.updated_by.name}`
      : `Last updated ${formatted}`
  } else {
    lastUpdatedText.value = 'Using default system policy'
  }
}

async function fetchPolicy() {
  isLoading.value = true
  loadError.value = null
  try {
    const { data } = await authService.getAdminPasswordPolicy()
    if (data?.policy) {
      applyPolicy(data.policy)
    }
  } catch (err: any) {
    loadError.value = err?.response?.status ?? 500
  } finally {
    isLoading.value = false
  }
}

function resetToDefaults() {
  form.max_password_age_days = 90
  form.password_history_count = 5
  form.temp_password_expiry_hours = 48
  form.change_cooldown_hours = 24
  form.min_length = 12
  form.force_change_window_minutes = 15
  fieldErrors.value = {}
}

async function handleSave() {
  isSaving.value = true
  fieldErrors.value = {}
  try {
    const { data } = await authService.updateAdminPasswordPolicy({ ...form })
    if (data?.policy) {
      applyPolicy(data.policy)
    }
    addToast({
      message: data?.message || 'Password policy updated successfully.',
      type: 'success',
      duration: 4000,
    })
  } catch (err: any) {
    if (err?.response?.status === 422) {
      fieldErrors.value = err.response.data.errors || {}
      return
    }
    addToast({
      message: err?.response?.data?.message || 'Failed to save password policy.',
      type: 'error',
      duration: 5000,
    })
  } finally {
    isSaving.value = false
  }
}

onMounted(fetchPolicy)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-[#1E293B] tracking-tight">Password Policy</h1>
        <p class="text-xs text-[#8D8B8F] mt-1">
          Configure password expiration, reuse history, and change window limits across all connected systems.
        </p>
      </div>
      <div v-if="!isLoading && !loadError" class="text-xs text-[#8D8B8F]">
        {{ lastUpdatedText }}
      </div>
    </div>

    <ErrorScreen
      v-if="loadError"
      :status="loadError"
      embedded
    />

    <!-- Skeleton Loader (ONE UI Spec) -->
    <div v-else-if="isLoading" role="status" class="grid grid-cols-1 md:grid-cols-2 gap-6">
      <span class="sr-only">Loading password policy</span>
      <div v-for="i in 2" :key="i" aria-hidden="true" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
        <div class="h-5 w-44 animate-pulse rounded bg-slate-100" />
        <div class="h-11 animate-pulse rounded-lg bg-slate-100" />
        <div class="h-11 animate-pulse rounded-lg bg-slate-100" />
        <div class="h-11 animate-pulse rounded-lg bg-slate-100" />
      </div>
    </div>

    <form v-else @submit.prevent="handleSave" class="space-y-6">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- Rotation & Expiry Limits -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-6">
          <div class="flex items-center gap-3 pb-4 border-b border-slate-100">
            <div class="w-10 h-10 rounded-xl bg-[#EFF6FF] text-[#252578] flex items-center justify-center">
              <Clock :size="20" />
            </div>
            <div>
              <h2 class="text-base font-bold text-[#1E293B]">Expiration &amp; Time Limits</h2>
              <p class="text-xs text-[#8D8B8F]">Control rotation cycles and temporary credential lifespans.</p>
            </div>
          </div>

          <div class="space-y-2">
            <label for="max-password-age" class="block text-xs font-semibold text-[#1E293B] uppercase tracking-wide">
              Maximum Password Age (Days)
            </label>
            <input
              id="max-password-age"
              v-model.number="form.max_password_age_days"
              type="number"
              min="0"
              max="3650"
              required
              class="w-full h-11 px-4 rounded-lg border border-slate-200 text-sm text-[#1E293B] focus:outline-none focus:border-[#2E85D8] focus:ring-2 focus:ring-[#2E85D8]/20"
            />
            <p class="text-xs text-[#8D8B8F]">Default: 90 days. Set to 0 to disable automatic password expiration.</p>
            <p v-if="fieldErrors.max_password_age_days" class="text-xs text-[#EF4444]">
              {{ fieldErrors.max_password_age_days[0] }}
            </p>
          </div>

          <div class="space-y-2">
            <label for="temp-expiry" class="block text-xs font-semibold text-[#1E293B] uppercase tracking-wide">
              Temporary Password Expiry (Hours)
            </label>
            <input
              id="temp-expiry"
              v-model.number="form.temp_password_expiry_hours"
              type="number"
              min="1"
              max="720"
              required
              class="w-full h-11 px-4 rounded-lg border border-slate-200 text-sm text-[#1E293B] focus:outline-none focus:border-[#2E85D8] focus:ring-2 focus:ring-[#2E85D8]/20"
            />
            <p class="text-xs text-[#8D8B8F]">Default: 48 hours. Unused temporary passwords expire after this window.</p>
            <p v-if="fieldErrors.temp_password_expiry_hours" class="text-xs text-[#EF4444]">
              {{ fieldErrors.temp_password_expiry_hours[0] }}
            </p>
          </div>

          <div class="space-y-2">
            <label for="force-window" class="block text-xs font-semibold text-[#1E293B] uppercase tracking-wide">
              Password Change Session Window (Minutes)
            </label>
            <input
              id="force-window"
              v-model.number="form.force_change_window_minutes"
              type="number"
              min="5"
              max="120"
              required
              class="w-full h-11 px-4 rounded-lg border border-slate-200 text-sm text-[#1E293B] focus:outline-none focus:border-[#2E85D8] focus:ring-2 focus:ring-[#2E85D8]/20"
            />
            <p class="text-xs text-[#8D8B8F]">Default: 15 minutes. Limits how long the forced password-change page stays valid.</p>
            <p v-if="fieldErrors.force_change_window_minutes" class="text-xs text-[#EF4444]">
              {{ fieldErrors.force_change_window_minutes[0] }}
            </p>
          </div>
        </div>

        <!-- History & Complexity Limitations -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-6">
          <div class="flex items-center gap-3 pb-4 border-b border-slate-100">
            <div class="w-10 h-10 rounded-xl bg-[#EFF6FF] text-[#252578] flex items-center justify-center">
              <History :size="20" />
            </div>
            <div>
              <h2 class="text-base font-bold text-[#1E293B]">Reuse History &amp; Limitations</h2>
              <p class="text-xs text-[#8D8B8F]">Prevent password recycling and rapid history-flushing changes.</p>
            </div>
          </div>

          <div class="space-y-2">
            <label for="history-count" class="block text-xs font-semibold text-[#1E293B] uppercase tracking-wide">
              Password History Depth
            </label>
            <input
              id="history-count"
              v-model.number="form.password_history_count"
              type="number"
              min="0"
              max="24"
              required
              class="w-full h-11 px-4 rounded-lg border border-slate-200 text-sm text-[#1E293B] focus:outline-none focus:border-[#2E85D8] focus:ring-2 focus:ring-[#2E85D8]/20"
            />
            <p class="text-xs text-[#8D8B8F]">Default: 5. Blocks users from reusing their last N passwords (0 = only block current password).</p>
            <p v-if="fieldErrors.password_history_count" class="text-xs text-[#EF4444]">
              {{ fieldErrors.password_history_count[0] }}
            </p>
          </div>

          <div class="space-y-2">
            <label for="cooldown-hours" class="block text-xs font-semibold text-[#1E293B] uppercase tracking-wide">
              Voluntary Change Cooldown (Hours)
            </label>
            <input
              id="cooldown-hours"
              v-model.number="form.change_cooldown_hours"
              type="number"
              min="0"
              max="720"
              required
              class="w-full h-11 px-4 rounded-lg border border-slate-200 text-sm text-[#1E293B] focus:outline-none focus:border-[#2E85D8] focus:ring-2 focus:ring-[#2E85D8]/20"
            />
            <p class="text-xs text-[#8D8B8F]">Default: 24 hours. Does not block first-login activation or forgot-password resets.</p>
            <p v-if="fieldErrors.change_cooldown_hours" class="text-xs text-[#EF4444]">
              {{ fieldErrors.change_cooldown_hours[0] }}
            </p>
          </div>

          <div class="space-y-2">
            <label for="min-length" class="block text-xs font-semibold text-[#1E293B] uppercase tracking-wide">
              Minimum Password Length (Characters)
            </label>
            <div class="relative">
              <KeyRound :size="16" class="absolute left-3.5 top-1/2 -translate-y-1/2 text-[#8D8B8F]" />
              <input
                id="min-length"
                v-model.number="form.min_length"
                type="number"
                min="8"
                max="64"
                required
                class="w-full h-11 pl-10 pr-4 rounded-lg border border-slate-200 text-sm text-[#1E293B] focus:outline-none focus:border-[#2E85D8] focus:ring-2 focus:ring-[#2E85D8]/20"
              />
            </div>
            <p class="text-xs text-[#8D8B8F]">Default: 12. Requires uppercase, lowercase, number, and symbol.</p>
            <p v-if="fieldErrors.min_length" class="text-xs text-[#EF4444]">
              {{ fieldErrors.min_length[0] }}
            </p>
          </div>
        </div>
      </div>

      <!-- Footer Actions -->
      <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-center gap-2.5 text-xs text-[#8D8B8F]">
          <ShieldCheck :size="18" class="text-[#10B981] shrink-0" />
          <span>Changes apply immediately to all subsequent logins, resets, and password updates.</span>
        </div>

        <div class="flex items-center gap-3">
          <button
            type="button"
            @click="resetToDefaults"
            :disabled="isSaving"
            class="h-11 px-4 rounded-lg border border-slate-200 text-xs font-semibold text-[#1E293B] hover:bg-slate-50 transition-colors inline-flex items-center gap-2 cursor-pointer disabled:opacity-50"
          >
            <RotateCcw :size="16" />
            <span>Reset Defaults</span>
          </button>

          <button
            type="submit"
            :disabled="isSaving"
            class="h-11 px-6 rounded-lg bg-[#252578] hover:bg-[#2F2F8E] active:scale-[0.98] text-white text-xs font-semibold transition-all inline-flex items-center gap-2 shadow-sm cursor-pointer disabled:opacity-60"
          >
            <Loader2 v-if="isSaving" :size="16" class="animate-spin" />
            <Save v-else :size="16" />
            <span>{{ isSaving ? 'Saving...' : 'Save Policy' }}</span>
          </button>
        </div>
      </div>
    </form>
  </div>
</template>
