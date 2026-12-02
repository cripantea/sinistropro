<template>
  <div>
    <input ref="input" type="file" multiple class="hidden" @change="aggiungi" />
    <button type="button" class="inline-flex items-center gap-1.5 text-sm text-gray-600 hover:text-gray-900 border border-gray-200 bg-white rounded-lg px-3 py-1.5" @click="input?.click()">
      📎 Allega foto o file
    </button>
    <ul v-if="files.length" class="mt-2 space-y-1">
      <li v-for="(f, i) in files" :key="`${f.name}-${f.size}-${i}`" class="flex items-center gap-2 text-xs text-gray-700 bg-white border border-gray-200 rounded-lg px-2.5 py-1.5">
        <span class="flex-1 min-w-0 truncate" :title="f.name">{{ eFoto(f.type) ? '🖼' : '📄' }} {{ f.name }}</span>
        <span class="text-gray-400 shrink-0">{{ dimensione(f.size) }}</span>
        <button type="button" class="text-gray-400 hover:text-red-600 shrink-0" title="Togli" @click="files = files.filter((_, j) => j !== i)">✕</button>
      </li>
    </ul>
    <label v-if="files.some((f) => eFoto(f.type))" class="mt-2 flex items-center gap-2 text-xs text-gray-600">
      <input v-model="fotoNelTesto" type="checkbox" class="rounded border-gray-300 text-indigo-600" />
      Mostra le foto dentro il testo (altrimenti partono come allegati)
    </label>
    <p v-if="errore" class="mt-1 text-xs text-red-600">{{ errore }}</p>
  </div>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { dimensione } from '@/chat'
import { MAX_NUMERO, eFoto, problemaFile } from '@/allegatiEmail'

const files = defineModel<File[]>({ required: true })
const fotoNelTesto = defineModel<boolean>('fotoNelTesto', { required: true })
const input = ref<HTMLInputElement | null>(null)
const errore = ref<string | null>(null)

function aggiungi() {
  errore.value = null
  let lista = [...files.value]
  for (const f of Array.from(input.value?.files ?? [])) {
    const problema = problemaFile(f, lista)
    if (problema) errore.value = problema
    else lista = [...lista, f]
  }
  files.value = lista.slice(0, MAX_NUMERO)
  if (input.value) input.value.value = ''
}
</script>
