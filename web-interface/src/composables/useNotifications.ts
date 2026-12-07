import { ref, computed } from 'vue'
import { dashboardService, type AuditLogEntry } from '@/services/dashboardService'

export type AlertSeverity = 'critical' | 'high' | 'medium' | 'info'

export interface NotificationAlert {
  id: number
  action: string
  title: string
  description: string
  severity: AlertSeverity
  category: string
  performedAt: string
  ipAddress: string
  userAgent: string
  actorName: string
  read: boolean
}

const STORAGE_KEY = 'sbsi_read_notification_ids'

function loadReadIds(): Set<number> {
  try {
    const raw = localStorage.getItem(STORAGE_KEY)
    if (!raw) return new Set()
    const parsed = JSON.parse(raw)
    return Array.isArray(parsed) ? new Set(parsed.map(Number)) : new Set()
  } catch {
    return new Set()
  }
}

function saveReadIds(ids: Set<number>) {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(Array.from(ids)))
  } catch {
    // ignore storage quota errors
  }
}

function classifyAction(action: string): { severity: AlertSeverity; category: string } {
  const upper = action.toUpperCase()
  if (
    upper.includes('REUSE') ||
    upper.includes('BREACH') ||
    upper.includes('REVOKED') ||
    upper.includes('LOCKED')
  ) {
    return { severity: 'critical', category: 'SECURITY ALERT' }
  }
  if (upper.includes('FAILED') || upper.includes('DENIED') || upper.includes('DELETE')) {
    return { severity: 'high', category: 'SECURITY ALERT' }
  }
  if (
    upper.includes('PASSWORD') ||
    upper.includes('ROLE') ||
    upper.includes('PERMISSION') ||
    upper.includes('UNUSUAL')
  ) {
    return { severity: 'medium', category: 'ACCESS CONTROL' }
  }
  return { severity: 'info', category: 'SYSTEM EVENT' }
}

function formatActionTitle(entry: AuditLogEntry): string {
  const { severity } = classifyAction(entry.action)
  const label = entry.action
    .replace(/[_-]+/g, ' ')
    .toLowerCase()
    .replace(/\b\w/g, (c) => c.toUpperCase())
  if (severity === 'critical' || severity === 'high' || severity === 'medium') {
    return `System Alert [${severity}]: ${label}`
  }
  return label
}

export function formatRelativeTime(isoDate?: string): string {
  if (!isoDate) return 'Just now'
  const date = new Date(isoDate)
  if (Number.isNaN(date.getTime())) return isoDate
  const diffSec = Math.max(0, Math.floor((Date.now() - date.getTime()) / 1000))
  if (diffSec < 60) return `${diffSec}s ago`
  const diffMin = Math.floor(diffSec / 60)
  if (diffMin < 60) return `${diffMin}m ago`
  const diffHr = Math.floor(diffMin / 60)
  if (diffHr < 24) return `${diffHr}h ago`
  const diffDays = Math.floor(diffHr / 24)
  return `${diffDays}d ago`
}

const rawEntries = ref<AuditLogEntry[]>([])
const readIds = ref<Set<number>>(loadReadIds())
const isLoading = ref(false)
const hasLoaded = ref(false)

export function useNotifications() {
  const notifications = computed<NotificationAlert[]>(() =>
    rawEntries.value.map((entry) => {
      const { severity, category } = classifyAction(entry.action)
      const actorName = entry.actor
        ? [entry.actor.first_name, entry.actor.last_name].filter(Boolean).join(' ').trim() ||
          entry.actor.email
        : 'System'

      return {
        id: entry.id,
        action: entry.action,
        title: formatActionTitle(entry),
        description: entry.description || `${entry.action} performed by ${actorName}.`,
        severity,
        category,
        performedAt: entry.performed_at || '',
        ipAddress: entry.ip_address || '127.0.0.1',
        userAgent: entry.user_agent || 'Internal Execution',
        actorName,
        read: readIds.value.has(entry.id),
      }
    }),
  )

  const unreadNotifications = computed(() => notifications.value.filter((n) => !n.read))
  const readNotifications = computed(() => notifications.value.filter((n) => n.read))
  const unreadCount = computed(() => unreadNotifications.value.length)

  const fetchNotifications = async (force = false) => {
    if (isLoading.value || (hasLoaded.value && !force)) return
    isLoading.value = true
    try {
      const res = await dashboardService.fetchAuditLogs({ per_page: 30 })
      rawEntries.value = res.data?.data ?? []
      hasLoaded.value = true
    } catch {
      // keep existing entries on transient error
    } finally {
      isLoading.value = false
    }
  }

  const markAsRead = (id: number) => {
    if (readIds.value.has(id)) return
    const next = new Set(readIds.value)
    next.add(id)
    readIds.value = next
    saveReadIds(next)
  }

  const markAllAsRead = () => {
    const next = new Set(readIds.value)
    for (const entry of rawEntries.value) {
      next.add(entry.id)
    }
    readIds.value = next
    saveReadIds(next)
  }

  return {
    notifications,
    unreadNotifications,
    readNotifications,
    unreadCount,
    isLoading,
    fetchNotifications,
    markAsRead,
    markAllAsRead,
  }
}
