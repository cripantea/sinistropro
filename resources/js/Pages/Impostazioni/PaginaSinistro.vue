<template>
  <ImpostazioniLayout>
    <form @submit.prevent="salva">
      <Sezione titolo="Pagina del sinistro" descrizione="Scegli in che ordine compaiono i riquadri nella pagina del sinistro e quali mostrare. Vale per tutto il team.">
        <ol class="divide-y divide-gray-100">
          <li
            v-for="(b, i) in form.blocchi"
            :key="b.chiave"
            class="flex items-center gap-3 py-2.5 rounded-lg"
            :class="{ 'bg-indigo-50': trascinato === i }"
            draggable="true"
            @dragstart="trascinato = i"
            @dragover.prevent
            @drop.prevent="lascia(i)"
            @dragend="trascinato = null"
          >
            <span class="cursor-grab text-gray-300 select-none px-1" title="Trascina per spostare" aria-hidden="true">⠿</span>
            <span class="w-6 text-xs text-gray-400 text-right tabular-nums">{{ i + 1 }}</span>
            <span class="flex-1 min-w-0 text-sm truncate" :class="b.visibile ? 'text-gray-800 font-medium' : 'text-gray-400 line-through'">{{ b.etichetta }}</span>

            <label v-if="b.nascondibile" class="flex items-center gap-1.5 text-xs text-gray-500 cursor-pointer shrink-0">
              <input v-model="b.visibile" type="checkbox" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" />
              Mostra
            </label>
            <span v-else class="text-xs text-gray-400 shrink-0" title="Stato e avviso restano sempre visibili">Sempre visibile</span>

            <div class="flex items-center gap-1 shrink-0">
              <button type="button" class="w-8 h-8 rounded-md border border-gray-200 text-gray-600 hover:bg-gray-50 disabled:opacity-30 disabled:cursor-not-allowed" :disabled="i === 0" :aria-label="`Sposta su ${b.etichetta}`" @click="sposta(i, -1)">↑</button>
              <button type="button" class="w-8 h-8 rounded-md border border-gray-200 text-gray-600 hover:bg-gray-50 disabled:opacity-30 disabled:cursor-not-allowed" :disabled="i === form.blocchi.length - 1" :aria-label="`Sposta giù ${b.etichetta}`" @click="sposta(i, 1)">↓</button>
            </div>
          </li>
        </ol>
        <template #azioni>
          <BottoneSalva :caricamento="form.processing" :salvato="form.recentlySuccessful" />
          <button type="button" class="ml-auto text-sm text-gray-500 hover:text-gray-800 hover:underline" @click="ripristina">Ripristina ordine predefinito</button>
        </template>
      </Sezione>
    </form>
  </ImpostazioniLayout>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import ImpostazioniLayout from '@/Components/Impostazioni/Layout.vue'
import Sezione from '@/Components/Impostazioni/Sezione.vue'
import BottoneSalva from '@/Components/Impostazioni/BottoneSalva.vue'

interface Blocco { chiave: string; etichetta: string; visibile: boolean; nascondibile: boolean }

const props = defineProps<{ blocchi: Blocco[]; predefiniti: Blocco[] }>()
const form = useForm({ blocchi: props.blocchi.map((b) => ({ ...b })) })
const trascinato = ref<number | null>(null)

function sposta(i: number, verso: number) {
  const j = i + verso
  if (j < 0 || j >= form.blocchi.length) return
  const lista = [...form.blocchi]
  ;[lista[i], lista[j]] = [lista[j], lista[i]]
  form.blocchi = lista
}

function lascia(i: number) {
  const da = trascinato.value
  trascinato.value = null
  if (da === null || da === i) return
  const lista = [...form.blocchi]
  const [b] = lista.splice(da, 1)
  lista.splice(i, 0, b)
  form.blocchi = lista
}

function ripristina() {
  form.blocchi = props.predefiniti.map((b) => ({ ...b }))
}

const salva = () => form.post(route('impostazioni.pagina-sinistro.update'), { preserveScroll: true })
</script>
