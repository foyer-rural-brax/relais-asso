<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue'
import type { RouteLocationRaw } from 'vue-router'

/**
 * Haut d'un écran qui a un retour : le lien, puis le titre (contenu du composant). Dès que ce haut sort de l'écran au
 * défilement, le retour et le titre tiennent sur une ligne dans l'en-tête. Règle de toute l'application.
 */
defineProps<{ to: RouteLocationRaw; label: string; title?: string }>()

const head = ref<HTMLElement>()
const away = ref(false)
let observer: IntersectionObserver | undefined

onMounted(() => {
  const height = document.querySelector('header')?.offsetHeight ?? 0
  observer = new IntersectionObserver(([entry]) => {
    away.value = !entry!.isIntersecting && entry!.boundingClientRect.top < height
  }, { rootMargin: `-${height}px 0px 0px 0px` })
  observer.observe(head.value!)
})
onBeforeUnmount(() => observer?.disconnect())
</script>

<template>
  <div ref="head">
    <UButton :to="to" variant="link" color="neutral" icon="i-lucide-arrow-left" class="-ml-2">{{ label }}</UButton>
    <slot />
  </div>
  <Teleport v-if="away && title" to="#page-bar">
    <RouterLink :to="to" :aria-label="`Retour : ${label}`"
      class="-my-1.5 -ml-2 flex size-11 shrink-0 items-center justify-center rounded-lg focus-visible:outline-2 focus-visible:outline-primary">
      <UIcon name="i-lucide-arrow-left" class="size-6" />
    </RouterLink>
    <strong class="truncate">{{ title }}</strong>
  </Teleport>
</template>
