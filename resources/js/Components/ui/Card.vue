<script setup>
import { cn } from '@/lib/utils';

defineProps({
  className: {
    type: [String, Array, Object],
    default: '',
  },
});
</script>

<template>
  <div
    :class="cn(
      'rounded-xl border border-slate-200 bg-card text-card-foreground shadow-2xs',
      className
    )"
  >
    <slot />
  </div>
</template>
