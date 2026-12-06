<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ArrowLeft } from 'lucide-vue-next'
import Button from '@/components/ui/button/Button.vue'
import { goBackFromError, markFailedView } from '@/router/errorRecovery'

const props = defineProps<{
  status?: number
  title?: string
  description?: string
  embedded?: boolean
}>()

const errorCopy: Record<number, { title: string; description: string }> = {
  403: { title: 'Access denied', description: 'You do not have permission to open this page.' },
  404: { title: 'Page not found', description: 'The page may have moved or the address may be incorrect.' },
  429: { title: 'Too many requests', description: 'Wait a moment before trying again.' },
  502: { title: 'Service unavailable', description: 'Please try again in a moment.' },
  503: { title: 'Service unavailable', description: 'Please try again in a moment.' },
  504: { title: 'Service took too long to respond', description: 'Please try again in a moment.' },
}

const copy = computed(() => props.status ? errorCopy[props.status] : undefined)
const title = computed(() => props.title ?? copy.value?.title ?? 'Something went wrong')
const description = computed(() => props.description ?? copy.value?.description ?? 'The Auth Portal could not load this page.')
const heading = ref<HTMLElement>()
const router = useRouter()
const mascotUrl = `${import.meta.env.BASE_URL}sbsi-mascot.png`

onMounted(() => {
  if (props.embedded) markFailedView(router.currentRoute.value.fullPath)
  heading.value?.focus()
})
</script>

<template>
  <component
    :is="embedded ? 'section' : 'main'"
    class="error-screen grid place-items-center p-4 font-sans sm:p-8"
    :class="embedded ? 'min-h-96' : 'min-h-screen'"
  >
    <div class="grid max-w-md justify-items-center gap-6 text-center">
      <img
        :src="mascotUrl"
        alt=""
        width="1494"
        height="1808"
        class="h-auto w-32 sm:w-48"
      />
      <div class="grid gap-2">
        <h1 ref="heading" tabindex="-1" class="text-2xl font-bold text-primary outline-none">
          <template v-if="status">{{ status }} · </template>{{ title }}
        </h1>
        <p class="text-sm text-slate-800">{{ description }}</p>
      </div>
      <Button @click="goBackFromError(router)">
        <ArrowLeft class="size-4" aria-hidden="true" />
        Go back
      </Button>
    </div>
  </component>
</template>

<style scoped>
.error-screen {
  background-color: #F8F9FA;
}
</style>
