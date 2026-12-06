<script setup lang="ts">
import { TriangleAlert } from 'lucide-vue-next'

defineProps<{ message: string }>()
</script>

<template>
  <p
    role="alert"
    class="flex items-start gap-2 rounded-md border border-[#FCD34D] bg-[#FFFDF0] p-4 font-sans text-sm text-[#1E293B]"
  >
    <TriangleAlert aria-hidden="true" class="size-5 shrink-0 text-[#D97706]" />
    {{ message }}
  </p>
</template>
