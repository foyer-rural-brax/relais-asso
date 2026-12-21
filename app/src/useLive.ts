import { liveQuery } from 'dexie'
import { onUnmounted, ref, shallowRef, watch } from 'vue'

/**
 * Lecture d'IndexedDB qui suit les écritures. `source` donne les paramètres de la requête : elle est relancée
 * quand ils changent.
 */
export function useLive<P, T>(source: () => P, query: (params: P) => Promise<T>) {
  const data = shallowRef<T>()
  const error = ref('')
  let sub: { unsubscribe(): void } | undefined
  watch(source, (params) => {
    sub?.unsubscribe()
    sub = liveQuery(() => query(params)).subscribe({
      next: (value) => { data.value = value },
      error: (e: unknown) => { error.value = e instanceof Error ? e.message : String(e) },
    })
  }, { immediate: true })
  onUnmounted(() => sub?.unsubscribe())
  return { data, error }
}
