<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { ShieldAlert, KeyRound, Bell, ArrowRight } from 'lucide-vue-next'
import { useNotifications, type NotificationAlert } from '@/composables/useNotifications'
import IncidentDetailsModal from './IncidentDetailsModal.vue'

const {
  notifications,
  unreadNotifications,
  readNotifications,
  unreadCount,
  isLoading,
  fetchNotifications,
  markAsRead,
  markAllAsRead,
} = useNotifications()

const activeTab = ref<'all' | 'unread' | 'read'>('all')
const timeFilter = ref<'all' | 'today' | '7d'>('all')
const selectedAlert = ref<NotificationAlert | null>(null)

onMounted(() => {
  fetchNotifications()
})

const filteredAlerts = computed(() => {
  let list = notifications.value
  if (activeTab.value === 'unread') {
    list = unreadNotifications.value
  } else if (activeTab.value === 'read') {
    list = readNotifications.value
  }

  if (timeFilter.value !== 'all') {
    const now = Date.now()
    const cutoff =
      timeFilter.value === 'today' ? now - 24 * 60 * 60 * 1000 : now - 7 * 24 * 60 * 60 * 1000
    list = list.filter((item) => {
      if (!item.performedAt) return true
      const ts = new Date(item.performedAt).getTime()
      return Number.isNaN(ts) || ts >= cutoff
    })
  }

  return list
})

const groupedAlerts = computed(() => {
  const todayStr = new Date().toDateString()
  const today: NotificationAlert[] = []
  const earlier: NotificationAlert[] = []

  for (const item of filteredAlerts.value) {
    const dt = item.performedAt ? new Date(item.performedAt) : null
    if (dt && !Number.isNaN(dt.getTime()) && dt.toDateString() === todayStr) {
      today.push(item)
    } else {
      earlier.push(item)
    }
  }

  const groups: { label: string; items: NotificationAlert[] }[] = []
  if (today.length) groups.push({ label: 'TODAY', items: today })
  if (earlier.length) groups.push({ label: 'EARLIER', items: earlier })
  return groups
})

const openAlertDetails = (alert: NotificationAlert) => {
  markAsRead(alert.id)
  selectedAlert.value = alert
}

const formatFullDate = (iso?: string) => {
  if (!iso) return ''
  const dt = new Date(iso)
  if (Number.isNaN(dt.getTime())) return iso
  return dt.toLocaleString('en-US', {
    month: 'short',
    day: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

const cardAccentClasses = (alert: NotificationAlert) => {
  if (alert.severity === 'critical' || alert.severity === 'high') {
    return 'border-l-4 border-l-red-500 border-red-200 bg-red-50/50'
  }
  if (alert.severity === 'medium') {
    return 'border-l-4 border-l-amber-500 border-amber-200 bg-amber-50/40'
  }
  return 'border-slate-200 bg-white'
}

const iconWrapperClasses = (alert: NotificationAlert) => {
  if (alert.severity === 'critical' || alert.severity === 'high') {
    return 'bg-red-100 text-red-600'
  }
  if (alert.severity === 'medium') {
    return 'bg-amber-100 text-amber-600'
  }
  return 'bg-[#EFF6FF] text-[#252578]'
}

const severityBadgeClasses = (alert: NotificationAlert) => {
  switch (alert.severity) {
    case 'critical':
      return 'bg-red-100 text-red-700 border-red-200'
    case 'high':
      return 'bg-orange-100 text-orange-700 border-orange-200'
    case 'medium':
      return 'bg-amber-100 text-amber-700 border-amber-200'
    default:
      return 'bg-blue-50 text-[#252578] border-blue-200'
  }
}

const severityText = (severity: NotificationAlert['severity']) => {
  switch (severity) {
    case 'critical':
      return 'Critical'
    case 'high':
      return 'High'
    case 'medium':
      return 'Medium'
    default:
      return 'Info'
  }
}
</script>

<template>
  <div class="space-y-6 font-sans">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-[#1E293B] tracking-tight">Notifications & Alerts</h1>
        <p class="text-sm text-[#8D8B8F] mt-1">
          Stay updated with real-time security alerts, access changes, and system audit events.
        </p>
      </div>

      <button
        type="button"
        @click="markAllAsRead"
        :disabled="unreadCount === 0"
        class="self-start sm:self-auto text-xs font-semibold text-[#2E85D8] hover:underline disabled:text-slate-400 disabled:no-underline cursor-pointer"
      >
        Mark all as read
      </button>
    </div>

    <!-- Filter Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
      <h2 class="text-base font-bold text-[#1E293B]">Notifications</h2>

      <div class="flex flex-wrap items-center gap-3">
        <select
          v-model="timeFilter"
          aria-label="Filter notifications by time"
          class="h-9 rounded-full border border-slate-200 bg-white px-4 text-xs font-medium text-[#1E293B] focus:outline-none focus:ring-2 focus:ring-[#2E85D8]"
        >
          <option value="all">All Time</option>
          <option value="today">Today</option>
          <option value="7d">Last 7 Days</option>
        </select>

        <div class="inline-flex items-center rounded-full bg-slate-100 p-1 gap-1">
          <button
            type="button"
            @click="activeTab = 'all'"
            class="px-3 py-1 rounded-full text-xs font-semibold transition-colors cursor-pointer flex items-center gap-1.5"
            :class="activeTab === 'all' ? 'bg-white text-[#1E293B] shadow-sm' : 'text-[#8D8B8F] hover:text-[#1E293B]'"
          >
            <span>All</span>
            <span class="px-1.5 py-0.5 rounded-full bg-slate-100 text-[10px] font-bold text-slate-600">
              {{ notifications.length }}
            </span>
          </button>
          <button
            type="button"
            @click="activeTab = 'unread'"
            class="px-3 py-1 rounded-full text-xs font-semibold transition-colors cursor-pointer flex items-center gap-1.5"
            :class="activeTab === 'unread' ? 'bg-white text-[#1E293B] shadow-sm' : 'text-[#8D8B8F] hover:text-[#1E293B]'"
          >
            <span>Unread</span>
            <span class="px-1.5 py-0.5 rounded-full bg-[#EFF6FF] text-[10px] font-bold text-[#2E85D8]">
              {{ unreadCount }}
            </span>
          </button>
          <button
            type="button"
            @click="activeTab = 'read'"
            class="px-3 py-1 rounded-full text-xs font-semibold transition-colors cursor-pointer flex items-center gap-1.5"
            :class="activeTab === 'read' ? 'bg-white text-[#1E293B] shadow-sm' : 'text-[#8D8B8F] hover:text-[#1E293B]'"
          >
            <span>Read</span>
            <span class="px-1.5 py-0.5 rounded-full bg-slate-100 text-[10px] font-bold text-slate-600">
              {{ readNotifications.length }}
            </span>
          </button>
        </div>
      </div>
    </div>

    <!-- Skeleton Loader -->
    <div v-if="isLoading" class="space-y-4">
      <div
        v-for="n in 3"
        :key="n"
        class="rounded-2xl border border-slate-200 bg-white p-6 animate-pulse flex items-start gap-4"
      >
        <div class="w-10 h-10 rounded-full bg-slate-200 shrink-0"></div>
        <div class="flex-1 space-y-2">
          <div class="h-4 w-1/3 bg-slate-200 rounded"></div>
          <div class="h-3 w-2/3 bg-slate-200 rounded"></div>
          <div class="h-3 w-28 bg-slate-200 rounded"></div>
        </div>
      </div>
    </div>

    <!-- Empty State -->
    <div
      v-else-if="groupedAlerts.length === 0"
      class="rounded-2xl border border-slate-200 bg-white p-12 text-center"
    >
      <div class="w-12 h-12 rounded-full bg-[#EFF6FF] text-[#252578] flex items-center justify-center mx-auto mb-3">
        <Bell :size="22" />
      </div>
      <p class="text-sm font-semibold text-[#1E293B]">No notifications found</p>
      <p class="text-xs text-[#8D8B8F] mt-1">
        There are no alerts matching the selected filter.
      </p>
    </div>

    <!-- Grouped Notification Cards -->
    <div v-else class="space-y-6">
      <div v-for="group in groupedAlerts" :key="group.label" class="space-y-3">
        <h3 class="text-[11px] font-bold text-[#8086A3] uppercase tracking-wider">
          {{ group.label }}
        </h3>

        <div class="space-y-3">
          <div
            v-for="alert in group.items"
            :key="alert.id"
            class="rounded-2xl border p-5 transition-all hover:shadow-sm"
            :class="cardAccentClasses(alert)"
          >
            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
              <div class="flex items-start gap-4 min-w-0">
                <div
                  class="w-10 h-10 rounded-full flex items-center justify-center shrink-0"
                  :class="iconWrapperClasses(alert)"
                >
                  <ShieldAlert v-if="alert.severity === 'critical' || alert.severity === 'high'" :size="18" />
                  <KeyRound v-else-if="alert.severity === 'medium'" :size="18" />
                  <Bell v-else :size="18" />
                </div>

                <div class="min-w-0 space-y-1.5">
                  <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm font-bold text-[#1E293B]">
                      {{ alert.title }}
                    </span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold bg-white/80 border border-slate-200 text-slate-700">
                      {{ alert.category }}
                    </span>
                    <span
                      class="px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                      :class="severityBadgeClasses(alert)"
                    >
                      {{ severityText(alert.severity) }}
                    </span>
                    <span
                      v-if="!alert.read"
                      class="w-2 h-2 rounded-full bg-[#2E85D8]"
                      title="Unread"
                    ></span>
                  </div>

                  <p class="text-xs text-slate-700 leading-relaxed">
                    {{ alert.description }}
                  </p>

                  <button
                    type="button"
                    @click="openAlertDetails(alert)"
                    class="inline-flex items-center gap-1 text-xs font-semibold text-[#2E85D8] hover:underline cursor-pointer pt-0.5"
                  >
                    <span>Inspect Incident Details</span>
                    <ArrowRight :size="12" />
                  </button>
                </div>
              </div>

              <span class="text-[11px] text-[#8D8B8F] whitespace-nowrap shrink-0">
                {{ formatFullDate(alert.performedAt) }}
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>

    <IncidentDetailsModal :alert="selectedAlert" @close="selectedAlert = null" />
  </div>
</template>
