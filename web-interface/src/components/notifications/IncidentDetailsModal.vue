<script setup lang="ts">
import { computed } from 'vue'
import { ShieldAlert, AlertTriangle, Server, Globe, Clock, Lock, X } from 'lucide-vue-next'
import type { NotificationAlert } from '@/composables/useNotifications'

const props = defineProps<{
  alert: NotificationAlert | null
}>()

const emit = defineEmits<{
  (e: 'close'): void
}>()

const headerClasses = computed(() => {
  switch (props.alert?.severity) {
    case 'critical':
      return 'bg-gradient-to-r from-[#991B1B] to-[#DC2626] text-white'
    case 'high':
      return 'bg-gradient-to-r from-[#B45309] to-[#D97706] text-white'
    case 'medium':
      return 'bg-gradient-to-r from-[#252578] to-[#2E85D8] text-white'
    default:
      return 'bg-gradient-to-r from-[#252578] to-[#3A3A85] text-white'
  }
})

const severityLabel = computed(() => {
  switch (props.alert?.severity) {
    case 'critical':
      return 'CRITICAL INCIDENT'
    case 'high':
      return 'HIGH SEVERITY'
    case 'medium':
      return 'MEDIUM ALERT'
    default:
      return 'SYSTEM EVENT'
  }
})

const formattedTimestamp = computed(() => {
  if (!props.alert?.performedAt) return 'Unknown'
  const date = new Date(props.alert.performedAt)
  if (Number.isNaN(date.getTime())) return props.alert.performedAt
  return date.toLocaleString('en-US', {
    month: 'short',
    day: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
})
</script>

<template>
  <Teleport to="body">
    <div
      v-if="alert"
      class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-[2px]"
      role="dialog"
      aria-modal="true"
      aria-labelledby="incident-modal-title"
      @click.self="emit('close')"
    >
      <div class="w-full max-w-2xl rounded-2xl bg-white shadow-2xl overflow-hidden border border-slate-200 font-sans">
        <!-- Severity Header -->
        <div class="px-6 py-5 flex items-start justify-between gap-4" :class="headerClasses">
          <div class="flex items-start gap-4 min-w-0">
            <div class="w-11 h-11 rounded-xl bg-white/15 flex items-center justify-center shrink-0">
              <ShieldAlert :size="22" />
            </div>
            <div class="min-w-0">
              <div class="flex items-center gap-2 flex-wrap">
                <span class="px-2 py-0.5 rounded bg-white/20 text-[10px] font-bold uppercase tracking-wider">
                  {{ severityLabel }}
                </span>
                <span class="text-xs text-white/80 font-mono">
                  INC-AUTH-{{ String(alert.id).padStart(5, '0') }}
                </span>
              </div>
              <h3 id="incident-modal-title" class="text-lg font-bold mt-1.5 leading-snug">
                {{ alert.title }}
              </h3>
              <p class="text-xs text-white/90 mt-1 leading-relaxed">
                {{ alert.description }}
              </p>
            </div>
          </div>

          <button
            type="button"
            @click="emit('close')"
            class="p-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white transition-colors shrink-0 cursor-pointer"
            aria-label="Close incident details"
          >
            <X :size="18" />
          </button>
        </div>

        <!-- Body -->
        <div class="p-6 space-y-4 max-h-[65vh] overflow-y-auto">
          <!-- Telemetry Banner -->
          <div class="rounded-xl border border-amber-200 bg-amber-50/70 p-4 flex items-start gap-3">
            <AlertTriangle :size="18" class="text-amber-600 shrink-0 mt-0.5" />
            <div>
              <p class="text-xs font-bold text-amber-900">Telemetry Alert & Sanitized Event</p>
              <p class="text-xs text-amber-800 mt-0.5 leading-relaxed">
                All sensitive variables, credentials, and tokens are scrubbed before alert ingestion and persistent audit logging.
              </p>
            </div>
          </div>

          <!-- Incident Origin & Scope -->
          <div class="rounded-xl border border-slate-200 p-4 space-y-4">
            <div class="flex items-center gap-2 text-[11px] font-bold text-[#1E293B] uppercase tracking-wider">
              <Server :size="14" class="text-[#252578]" />
              <span>Incident Origin & Scope</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
              <div>
                <span class="text-[#8D8B8F] block">Service Origin</span>
                <span class="inline-block mt-1 px-2 py-0.5 rounded bg-slate-100 font-mono font-semibold text-[#1E293B]">
                  auth-service
                </span>
              </div>
              <div>
                <span class="text-[#8D8B8F] block">Action Identifier</span>
                <span class="mt-1 block font-semibold text-[#1E293B] font-mono">
                  {{ alert.action }}
                </span>
              </div>
              <div>
                <span class="text-[#8D8B8F] block">Client IP</span>
                <span class="mt-1 block font-semibold text-[#1E293B] font-mono">
                  {{ alert.ipAddress }}
                </span>
              </div>
              <div>
                <span class="text-[#8D8B8F] block">User or Principal</span>
                <span class="mt-1 block font-semibold text-[#1E293B]">
                  {{ alert.actorName }}
                </span>
              </div>
            </div>

            <div class="text-xs">
              <div class="flex items-center gap-1.5 text-[#8D8B8F] mb-1">
                <Globe :size="13" />
                <span>User Agent</span>
              </div>
              <div class="rounded-lg bg-slate-50 border border-slate-200 px-3 py-2 font-mono text-[11px] text-slate-700 break-all">
                {{ alert.userAgent }}
              </div>
            </div>
          </div>

          <!-- Timestamp -->
          <div class="rounded-xl border border-slate-200 p-4">
            <div class="flex items-center gap-2 text-[11px] font-bold text-[#1E293B] uppercase tracking-wider mb-3">
              <Clock :size="14" class="text-[#252578]" />
              <span>Timestamp & Reference</span>
            </div>
            <div class="text-xs">
              <span class="text-[#8D8B8F] block">Event Timestamp</span>
              <span class="mt-1 block font-semibold text-[#1E293B]">
                {{ formattedTimestamp }}
              </span>
            </div>
          </div>
        </div>

        <!-- Footer -->
        <div class="px-6 py-4 bg-slate-50 border-t border-slate-200 flex items-center justify-between gap-4">
          <div class="flex items-center gap-1.5 text-xs text-[#8D8B8F]">
            <Lock :size="13" />
            <span>Audit logged to security ledger</span>
          </div>
          <button
            type="button"
            @click="emit('close')"
            class="px-5 py-2 rounded-lg bg-[#252578] hover:bg-[#1e1e66] text-white text-xs font-semibold transition-colors cursor-pointer"
          >
            Dismiss
          </button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
