<script setup lang="ts">
import { Primitive } from 'radix-vue'
</script>

<template>
  <Primitive
    as="button"
    type="button"
    class="inline-flex min-h-12 items-center justify-center gap-2 rounded-md bg-primary px-4 py-2 font-sans text-sm font-bold text-white shadow-sm transition-colors hover:bg-primary/90 active:scale-[0.98] active:bg-[#1E1E66] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-secondary focus-visible:ring-offset-2"
  >
    <slot />
  </Primitive>
</template>
