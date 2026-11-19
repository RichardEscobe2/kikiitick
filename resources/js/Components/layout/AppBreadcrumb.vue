<script setup>
import { ChevronRight } from 'lucide-vue-next';

defineProps({
  /** [{ label, to? }] — el último elemento es la página actual. */
  items: { type: Array, default: () => [] },
});
</script>

<template>
  <nav v-if="items.length" aria-label="Migas de pan">
    <ol class="flex flex-wrap items-center gap-1 text-sm text-ink-muted">
      <li
        v-for="(item, i) in items"
        :key="item.label + i"
        class="flex items-center gap-1"
        :aria-current="i === items.length - 1 ? 'page' : undefined"
      >
        <ChevronRight v-if="i > 0" class="size-4 shrink-0 opacity-60" aria-hidden="true" />
        <router-link
          v-if="item.to && i < items.length - 1"
          :to="item.to"
          class="rounded hover:text-brand-text hover:underline"
        >{{ item.label }}</router-link>
        <span v-else :class="i === items.length - 1 ? 'font-semibold text-ink' : ''">{{ item.label }}</span>
      </li>
    </ol>
  </nav>
</template>
