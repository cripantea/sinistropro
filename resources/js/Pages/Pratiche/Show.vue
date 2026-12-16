<template>
  <AuthenticatedLayout>
    <template #header>
      <div class="flex items-center justify-between gap-4">
        <div class="flex items-center gap-3 min-w-0">
          <TastoIndietro :href="ritorno.href">{{ ritorno.etichetta }}</TastoIndietro>
          <h2 class="text-xl font-semibold text-gray-800 leading-tight truncate">
            Sinistro <span class="font-mono text-indigo-600">{{ pratica.numero ?? '#' + pratica.id }}</span>
          </h2>
        </div>
        <div class="flex items-center gap-2 shrink-0">
          <Link
            :href="route('pratiche.edit', pratica.id)"
            class="inline-flex items-center h-10 px-4 rounded-lg border border-gray-300 bg-white text-[15px] font-semibold text-gray-800 hover:bg-gray-50 transition"
          >Modifica</Link>
          <button
            v-if="puoEliminare"
            type="button"
            @click="eliminaSinistro"
            class="inline-flex items-center h-10 px-4 rounded-lg border border-red-200 bg-white text-[15px] font-semibold text-red-600 hover:bg-red-50 hover:border-red-400 transition"
          >Elimina</button>
          <a
            :href="route('pratiche.export-pdf', pratica.id)"
            target="_blank"
            class="inline-flex items-center gap-2 h-10 px-4 bg-red-600 text-white text-[15px] font-semibold rounded-lg hover:bg-red-700 transition"
          >
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
            Scarica Pacchetto PDF
          </a>
        </div>
      </div>
    </template>

    <!-- Flash messages -->
    <Transition enter-active-class="transition" enter-from-class="opacity-0" leave-active-class="transition" leave-to-class="opacity-0">
      <div v-if="flash?.success" class="bg-green-50 border-l-4 border-green-500 px-4 py-3 text-sm text-green-800 mx-4 mt-4 rounded">
        {{ flash.success }}
      </div>
    </Transition>

    <!-- Prova: dopo il primo sinistro, il passo successivo è caricare i clienti -->
    <div v-if="flash?.primi_passi === 'importa_clienti'" class="mx-4 mt-3 rounded-xl border border-sky-200 bg-sky-50 px-5 py-4 flex flex-wrap items-center gap-4">
      <div class="flex-1 min-w-[240px]">
        <p class="text-xs font-semibold uppercase tracking-wide text-sky-700">Primo sinistro fatto ✓ · passo 2 di 2</p>
        <p class="mt-1 text-sm text-slate-700">Ora carica tutti i tuoi clienti dall'Excel del gestionale: così ogni nuovo sinistro si apre in un attimo e partono i promemoria.</p>
      </div>
      <Link :href="route('clienti.import')" class="inline-flex items-center rounded-lg bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-700">Importa i clienti →</Link>
    </div>

    <!-- Blocchi nell'ordine scelto dall'agenzia (Impostazioni → Pagina sinistro): flex + order -->
    <div class="py-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col gap-4">

      <!-- Nominativo cliente -->
      <div v-if="pratica.cliente && mostra('cliente')" :style="posto('cliente')" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 flex items-center gap-4">
        <div class="flex-shrink-0 w-10 h-10 bg-indigo-100 text-indigo-600 rounded-full flex items-center justify-center text-sm font-bold">
          {{ initials(pratica.cliente.nome) }}
        </div>
        <div>
          <span class="text-gray-400 text-xs uppercase tracking-wide">Cliente</span>
          <p class="text-base font-semibold text-gray-900 mt-0.5">{{ pratica.cliente.nome }}</p>
        </div>
        <!-- Compagnia: sempre visibile e modificabile qui (i sinistri vecchi l'avevano vuota e non si poteva più aggiungere) -->
        <div v-if="pratica.compagnia || compagnieScelta.length > 0" class="ml-6">
          <span class="text-gray-400 text-xs uppercase tracking-wide">Compagnia</span>
          <select
            v-if="compagniaAperta"
            :value="pratica.compagnia ?? ''"
            class="block mt-0.5 rounded-lg border border-gray-300 px-2 py-1 text-sm bg-white focus:ring-2 focus:ring-indigo-500 outline-none"
            autofocus
            @change="salvaCompagnia(($event.target as HTMLSelectElement).value)"
            @blur="compagniaAperta = false"
            @keydown.esc="compagniaAperta = false"
          >
            <option value="">— Nessuna —</option>
            <option v-for="c in compagnieScelta" :key="c" :value="c">{{ c }}</option>
          </select>
          <button
            v-else
            type="button"
            class="group text-sm mt-0.5 flex items-center gap-1.5"
            :class="pratica.compagnia ? 'font-medium text-gray-800' : 'text-indigo-600 hover:underline'"
            :disabled="!puoModificareAvviso"
            :title="puoModificareAvviso ? 'Cambia la compagnia' : undefined"
            @click="compagniaAperta = true"
          >
            {{ pratica.compagnia ?? (puoModificareAvviso ? '+ Aggiungi' : '—') }}
            <svg v-if="pratica.compagnia && puoModificareAvviso" class="w-3.5 h-3.5 text-gray-400 group-hover:text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536M9 11l6.232-6.232a2.5 2.5 0 113.536 3.536L12.536 14.5H9V11z"/></svg>
          </button>
        </div>
        <div v-if="pratica.veicolo" class="ml-6">
          <span class="text-gray-400 text-xs uppercase tracking-wide">Veicolo</span>
          <p class="text-sm font-medium text-gray-800 mt-0.5">
            <span class="font-mono font-semibold">{{ pratica.veicolo.targa ?? '—' }}</span>
            <span class="text-gray-500 ml-1">{{ [pratica.veicolo.marca, pratica.veicolo.modello].filter(Boolean).join(" ") }}</span>
          </p>
        </div>
        <div v-if="pratica.conducente_nome || pratica.conducente_telefono" class="ml-6">
          <span class="text-gray-400 text-xs uppercase tracking-wide">Conducente</span>
          <p class="text-sm font-medium text-gray-800 mt-0.5">
            {{ pratica.conducente_nome ?? '—' }}
            <a v-if="pratica.conducente_telefono" :href="`tel:${pratica.conducente_telefono}`" class="text-indigo-600 hover:underline ml-1">{{ pratica.conducente_telefono }}</a>
          </p>
        </div>
        <div v-if="pratica.cliente.telefono" class="ml-auto text-right">
          <span class="text-gray-400 text-xs uppercase tracking-wide">Telefono</span>
          <p class="text-sm font-medium text-gray-800 mt-0.5">{{ pratica.cliente.telefono }}</p>
        </div>
        <div v-if="pratica.cliente.email" :class="pratica.cliente.telefono ? '' : 'ml-auto'" class="text-right">
          <span class="text-gray-400 text-xs uppercase tracking-wide">Email</span>
          <p class="text-sm font-medium text-gray-800 mt-0.5">{{ pratica.cliente.email }}</p>
        </div>
        <Link
          :href="route('clienti.edit', { cliente: pratica.cliente.id, ritorno: $page.url })"
          class="flex-shrink-0 ml-auto inline-flex items-center h-9 px-3.5 rounded-lg border border-gray-300 bg-white text-sm font-semibold text-gray-800 hover:bg-gray-50 transition"
          :class="{ 'ml-0': pratica.cliente.telefono || pratica.cliente.email }"
        >Modifica cliente</Link>
      </div>

      <!-- Metadati essenziali -->
      <div :style="posto('stato')" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
          <div>
            <span class="text-gray-400 text-xs uppercase tracking-wide">Creato da</span>
            <p class="font-medium text-gray-800 text-sm mt-0.5">{{ pratica.utente_creatore?.name ?? '—' }}</p>
          </div>
          <div>
            <span class="text-gray-400 text-xs uppercase tracking-wide">Data creazione</span>
            <p class="font-medium text-gray-800 text-sm mt-0.5">{{ formatDate(pratica.created_at) }}</p>
          </div>
          <div>
            <span class="text-gray-400 text-xs uppercase tracking-wide">Data apertura</span>
            <p class="font-medium text-gray-800 text-sm mt-0.5">{{ formatDate(pratica.created_at) }}</p>
          </div>
          <div>
            <span class="text-gray-400 text-xs uppercase tracking-wide">Prossimo avviso</span>
            <p v-if="pratica.current_status?.is_closed" class="text-sm mt-0.5 text-gray-400">Nessuno (sinistro chiuso)</p>
            <form v-else-if="avviso.aperto" class="mt-1 space-y-1.5" @submit.prevent="salvaAvviso">
              <input v-model="avviso.form.data_prossimo_avviso" type="date" :min="oggiIso" class="w-full rounded-lg border border-gray-300 px-2 py-1 text-sm" />
              <div class="flex flex-wrap gap-1">
                <button v-for="g in [3, 7, 15, 30]" :key="g" type="button" class="text-[11px] px-1.5 py-0.5 rounded bg-gray-100 hover:bg-gray-200 text-gray-700" @click="avviso.form.data_prossimo_avviso = traGiorni(g)">+{{ g }} gg</button>
              </div>
              <p v-if="avviso.form.errors.data_prossimo_avviso" class="text-xs text-red-600">{{ avviso.form.errors.data_prossimo_avviso }}</p>
              <div class="flex items-center gap-2 text-xs">
                <button type="submit" :disabled="avviso.form.processing" class="font-semibold text-white bg-indigo-600 hover:bg-indigo-700 rounded px-2 py-1 disabled:opacity-50">Salva</button>
                <button type="button" class="text-gray-500 hover:text-gray-800" @click="avviso.aperto = false">Annulla</button>
                <button type="button" class="ml-auto text-gray-400 hover:text-red-600" title="Nessun promemoria per questo sinistro" @click="avviso.form.data_prossimo_avviso = ''; salvaAvviso()">Nessun avviso</button>
              </div>
            </form>
            <button
              v-else
              type="button"
              class="group text-sm mt-0.5 flex items-center gap-1.5"
              :class="isOverdue(pratica.data_prossimo_avviso) ? 'text-red-600 font-semibold' : 'font-medium text-gray-800'"
              :title="puoModificareAvviso ? 'Cambia la data del prossimo avviso' : undefined"
              :disabled="!puoModificareAvviso"
              @click="apriAvviso"
            >
              {{ pratica.data_prossimo_avviso ? formatDate(pratica.data_prossimo_avviso) : 'Nessun avviso' }}
              <svg v-if="puoModificareAvviso" class="w-3.5 h-3.5 text-gray-400 group-hover:text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536M9 11l6.232-6.232a2.5 2.5 0 113.536 3.536L12.536 14.5H9V11z"/></svg>
            </button>
          </div>
          <div>
            <span class="text-gray-400 text-xs uppercase tracking-wide">Stato attuale</span>
            <div class="mt-0.5">
              <span
                v-if="pratica.current_status"
                class="inline-flex items-center px-3 py-0.5 rounded-full text-xs font-semibold"
                :style="{ backgroundColor: pratica.current_status.color + '22', color: pratica.current_status.color }"
              >
                {{ pratica.current_status.name }}
              </span>
              <span v-else class="text-gray-400 text-xs italic">Nessuno stato</span>
            </div>
          </div>
        </div>
        <div class="mt-4 pt-4 border-t border-gray-100 flex items-start gap-3">
          <span class="text-gray-400 text-xs uppercase tracking-wide pt-0.5 shrink-0">Tag</span>
          <TagEditor :pratica-id="pratica.id" :tags="pratica.tags ?? []" :suggeriti="tagUsati" :modificabile="puoModificareAvviso" />
        </div>
      </div>

      <!-- NOTE: in alto, subito sotto i dati principali (richiesta Infortunistica Milano) -->
      <div v-if="mostra('note')" :style="posto('note')" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex flex-col">
        <h3 class="text-sm font-semibold text-gray-700 mb-4">Note</h3>

        <div class="flex-1 overflow-y-auto max-h-96 space-y-4 mb-4 pr-1">
          <p v-if="pratica.note.length === 0" class="text-sm text-gray-400 italic text-center py-6">
            Nessuna nota ancora.
          </p>
          <div v-for="nota in pratica.note" :key="nota.id" class="flex gap-3">
            <div class="flex-shrink-0 w-8 h-8 bg-indigo-100 text-indigo-600 rounded-full flex items-center justify-center text-xs font-bold">
              {{ initials(nota.user?.name) }}
            </div>
            <div class="flex-1 bg-gray-50 rounded-xl px-3.5 py-2.5">
              <div class="flex items-center justify-between gap-2 mb-1">
                <span class="text-xs font-semibold text-gray-700">{{ nota.user?.name ?? 'Utente eliminato' }}</span>
                <span class="text-xs text-gray-400">{{ formatDatetime(nota.created_at) }}</span>
              </div>
              <form v-if="notaInModifica === nota.id" @submit.prevent="salvaNota(nota.id)">
                <textarea v-model="modificaForm.nota" rows="3" maxlength="5000"
                  class="w-full text-sm border border-gray-300 rounded-lg px-2.5 py-2 focus:outline-none focus:ring-2 focus:ring-indigo-400 resize-none"></textarea>
                <p v-if="modificaForm.errors.nota" class="text-xs text-red-600 mt-1">{{ modificaForm.errors.nota }}</p>
                <div class="mt-1.5 flex justify-end gap-3">
                  <button type="button" @click="notaInModifica = null" class="text-xs text-gray-500 hover:text-gray-700">Annulla</button>
                  <button type="submit" :disabled="modificaForm.processing || !modificaForm.nota.trim()"
                    class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 disabled:opacity-50">Salva</button>
                </div>
              </form>
              <template v-else>
                <p class="text-sm text-gray-700 whitespace-pre-line">{{ nota.nota }}</p>
                <div class="mt-1.5 flex items-center justify-end gap-3">
                  <span v-if="nota.updated_at && nota.updated_at !== nota.created_at" class="mr-auto text-xs text-gray-400 italic">modificata</span>
                  <button
                    v-if="canDeleteNota(nota)"
                    @click="modificaNota(nota)"
                    class="text-xs text-indigo-500 hover:text-indigo-700 transition"
                  >Modifica</button>
                  <button
                    v-if="canDeleteNota(nota)"
                    @click="deleteNota(nota.id)"
                    class="text-xs text-red-400 hover:text-red-600 transition"
                  >Elimina</button>
                </div>
              </template>
            </div>
          </div>
        </div>

        <form @submit.prevent="submitNota" class="border-t border-gray-100 pt-4">
          <textarea
            v-model="notaForm.nota"
            rows="3"
            placeholder="Scrivi una nota…"
            class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 resize-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent outline-none"
          />
          <p v-if="notaForm.errors.nota" class="text-xs text-red-600 mt-1">{{ notaForm.errors.nota }}</p>
          <button
            type="submit"
            :disabled="notaForm.processing || !notaForm.nota.trim()"
            class="mt-2 w-full bg-indigo-600 text-white text-sm font-medium py-2 rounded-lg hover:bg-indigo-700 transition disabled:opacity-50"
          >
            Aggiungi nota
          </button>
        </form>
      </div>

      <!-- Dati del sinistro (solo se il tenant ha campi personalizzati configurati) -->
      <div v-if="schema.length > 0 && mostra('campi')" :style="posto('campi')" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4">
        <h3 class="text-sm font-semibold text-gray-700 mb-3">Dati del sinistro</h3>
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4">
          <div v-for="field in schema" :key="field.name">
            <span class="text-gray-400 text-xs uppercase tracking-wide">{{ field.label }}</span>
            <p class="mt-0.5 text-sm font-medium text-gray-800">
              <template v-if="field.type === 'boolean'">
                <span :class="customFields[field.name] ? 'text-green-600' : 'text-gray-400'">
                  {{ customFields[field.name] ? 'Sì' : 'No' }}
                </span>
              </template>
              <template v-else-if="field.type === 'date' && customFields[field.name]">{{ formatDate(String(customFields[field.name])) }}</template>
              <template v-else>{{ customFields[field.name] ?? '—' }}</template>
            </p>
          </div>
        </div>
      </div>

      <!-- Perito / Carrozzeria -->
      <div v-if="mostra('contatti')" :style="posto('contatti')" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-sm font-semibold text-gray-700">{{ categorieRubrica.length ? 'Contatti del sinistro' : 'Perito / Carrozzeria' }}</h3>
          <Link :href="route('rubrica.index')" class="text-xs text-indigo-600 hover:underline">Gestisci rubrica</Link>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">

          <!-- Perito -->
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Perito assegnato</label>
            <select
              v-model="ispezioneForm.perito_contatto_id"
              class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-transparent outline-none bg-white"
              :disabled="ispezioneForm.processing"
            >
              <option :value="null">— Nessuno —</option>
              <option v-for="u in periti" :key="u.id" :value="u.id">{{ u.nome }}</option>
            </select>
          </div>

          <!-- Carrozzeria -->
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Carrozzeria</label>
            <select
              v-model="ispezioneForm.carrozzeria_contatto_id"
              class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-transparent outline-none bg-white"
              :disabled="ispezioneForm.processing"
            >
              <option :value="null">— Nessuna —</option>
              <option v-for="u in carrozzerie" :key="u.id" :value="u.id">{{ u.nome }}</option>
            </select>
          </div>

          <!-- Altre categorie della rubrica (es. studio peritale): si salvano appena si sceglie -->
          <div v-for="c in categorieRubrica" :key="c.tag">
            <label class="block text-xs font-medium text-gray-600 mb-1 capitalize">{{ c.tag }}</label>
            <select
              :value="contattiSinistro[c.tag] ?? ''"
              class="w-full text-sm border border-gray-300 rounded-lg px-3 py-2 focus:ring-2 focus:ring-indigo-500 focus:border-transparent outline-none bg-white"
              @change="scegliContatto(c.tag, ($event.target as HTMLSelectElement).value)"
            >
              <option value="">— Nessuno —</option>
              <option v-for="u in c.contatti" :key="u.id" :value="u.id">{{ u.nome }}</option>
            </select>
            <p v-if="contattoScelto(c)" class="text-xs text-gray-500 mt-1 truncate">{{ [contattoScelto(c)?.email, contattoScelto(c)?.telefono].filter(Boolean).join(' · ') }}</p>
          </div>
        </div>
        <p v-if="contattiSalvati" class="text-xs text-emerald-600 mt-2">Salvato.</p>

        <div class="flex items-center gap-4 mt-4">
          <button
            type="button"
            :disabled="ispezioneForm.processing"
            @click="saveIspezione"
            class="inline-flex items-center gap-2 bg-indigo-600 text-white text-xs font-semibold px-4 py-2 rounded-lg hover:bg-indigo-700 transition disabled:opacity-50"
          >
            <svg v-if="ispezioneForm.processing" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"/></svg>
            Salva
          </button>
          <div class="flex gap-4 text-xs text-gray-500">
            <span v-if="ispezione?.perito_contatto">
              Perito: <span class="font-medium text-gray-700">{{ ispezione.perito_contatto.nome }}</span>
              <span v-if="ispezione.perito_contatto.telefono"> · {{ ispezione.perito_contatto.telefono }}</span>
            </span>
            <span v-if="ispezione?.carrozzeria_contatto">
              Carrozzeria: <span class="font-medium text-gray-700">{{ ispezione.carrozzeria_contatto.nome }}</span>
              <span v-if="ispezione.carrozzeria_contatto.telefono"> · {{ ispezione.carrozzeria_contatto.telefono }}</span>
            </span>
          </div>
        </div>
      </div>

      <!-- MODULI — una scheda per modulo, come le categorie, più "Compila tutti" -->
      <div v-if="moduliConPdf.length && mostra('moduli')" :style="posto('moduli')" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <div class="flex items-center justify-between gap-3 mb-4 flex-wrap">
          <div>
            <h3 class="text-sm font-semibold text-gray-700">Moduli</h3>
            <p class="text-xs text-gray-400">{{ moduliGenerati }} di {{ moduliConPdf.length }} generati</p>
          </div>
          <button
            type="button"
            @click="openTuttiModal"
            class="inline-flex items-center gap-2 h-10 px-4 bg-indigo-600 text-white text-[15px] font-semibold rounded-lg hover:bg-indigo-700 transition"
          >
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            Compila tutti i moduli
          </button>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div
            v-for="tpl in moduliConPdf"
            :key="tpl.id"
            class="rounded-xl border-2 bg-white p-4 transition-colors flex flex-col gap-3"
            :class="latestGeneratedAllegato(tpl.id) ? 'border-green-500' : draftModule(tpl.id) ? 'border-amber-300' : 'border-gray-200'"
          >
            <div class="flex items-start justify-between gap-2">
              <h4 class="text-sm font-semibold text-gray-800">{{ tpl.name }}</h4>
              <span
                class="shrink-0 text-[11px] font-semibold px-2 py-0.5 rounded-full"
                :class="latestGeneratedAllegato(tpl.id) ? 'bg-green-100 text-green-700' : draftModule(tpl.id) ? 'bg-amber-100 text-amber-700' : 'bg-gray-100 text-gray-500'"
              >
                {{ latestGeneratedAllegato(tpl.id) ? `Generato ${formatDate(latestGeneratedAllegato(tpl.id)!.created_at)}` : draftModule(tpl.id) ? 'Bozza salvata' : 'Da compilare' }}
              </span>
            </div>
            <div class="flex items-center gap-2 flex-wrap mt-auto">
              <template v-if="latestGeneratedAllegato(tpl.id)">
                <button
                  type="button"
                  @click="downloadAllegato(latestGeneratedAllegato(tpl.id)!.id)"
                  class="inline-flex items-center gap-1.5 h-9 px-3 text-sm font-semibold rounded-lg border border-green-300 text-green-700 bg-green-50 hover:bg-green-100"
                >↓ Scarica PDF</button>
                <button
                  type="button"
                  @click="rigenera(tpl.id)"
                  class="h-9 px-3 text-sm font-medium rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50"
                >Modifica e rigenera</button>
              </template>
              <button
                v-else
                type="button"
                @click="openGenerateModal(tpl)"
                class="h-9 px-3 text-sm font-semibold rounded-lg border transition"
                :class="draftModule(tpl.id) ? 'border-amber-300 text-amber-700 bg-amber-50 hover:bg-amber-100' : 'border-indigo-300 text-indigo-700 bg-indigo-50 hover:bg-indigo-100'"
              >{{ draftModule(tpl.id) ? 'Riprendi modulo' : 'Compila modulo' }}</button>
              <span v-if="recompileMsg[tpl.id]" class="text-xs font-medium" :class="recompileMsg[tpl.id]?.startsWith('✓') ? 'text-green-600' : 'text-amber-600'">
                {{ recompileMsg[tpl.id] }}
              </span>
            </div>
          </div>
        </div>
      </div>

      <!-- ALLEGATI — una riga per categoria -->
      <div v-if="mostra('allegati')" :style="posto('allegati')" class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
        <div class="flex items-center justify-between mb-4">
          <h3 class="text-sm font-semibold text-gray-700">Allegati</h3>
          <div class="flex items-center gap-3">
            <span class="text-xs text-gray-400">{{ allegatiList.length }} file totali</span>
            <a v-if="allegatiList.length" :href="route('pratiche.allegati.zip', pratica.id)"
              class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 border border-indigo-200 rounded-lg px-2.5 py-1 hover:bg-indigo-50">Scarica tutti (ZIP)</a>
            <a v-if="allegatiList.length" :href="route('pratiche.pdf-unico', pratica.id)"
              title="Indice, scheda del sinistro e tutti gli allegati in un solo PDF (è anche dentro lo ZIP)"
              class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 border border-indigo-200 rounded-lg px-2.5 py-1 hover:bg-indigo-50">Scarica PDF unico</a>
          </div>
        </div>

        <!-- Hidden shared file input -->
        <input ref="tileFileInput" type="file" multiple class="hidden" @change="handleTileFileInput"/>

        <div class="space-y-3">

          <!-- Una riga per categoria abilitata -->
          <div
            v-for="cat in categories"
            :key="cat.id"
            class="rounded-xl border-2 bg-white p-4 transition-colors"
            :class="isRowSigned(cat.id) ? 'border-green-500' : 'border-gray-200'"
          >
            <div class="flex items-center justify-between mb-3">
              <h4 class="text-sm font-semibold text-gray-700">{{ cat.name }}</h4>
              <span class="text-xs text-gray-400">{{ filesForCategory(cat.id).length }} file · max {{ cat.max_file_size_mb }} MB</span>
            </div>

            <div class="grid grid-cols-1 gap-4">

              <!-- Caricamento file firmati / documenti della categoria -->
              <div
                class="rounded-lg border-2 border-dashed transition-all overflow-hidden"
                :class="tileDragOver[cat.id] ? 'border-indigo-400 bg-indigo-50 shadow-md' : 'border-gray-200 bg-gray-50/70 hover:bg-gray-100'"
                @dragover.prevent="tileDragOver[cat.id] = true"
                @dragleave.prevent="tileDragOver[cat.id] = false"
                @drop.prevent="handleTileDrop($event, cat.id)"
              >
                <button
                  type="button"
                  class="w-full p-3 text-left flex items-center gap-2 cursor-pointer"
                  @click="openTilePicker(cat.id)"
                >
                  <svg class="w-4 h-4 text-indigo-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                  </svg>
                  <span class="text-xs text-gray-500">Trascina qui il file firmato o clicca per selezionarlo</span>
                </button>

                <!-- Coda upload -->
                <div v-if="queueForCategory(cat.id).length > 0" class="px-3 pb-2 space-y-1">
                  <div v-for="item in queueForCategory(cat.id)" :key="item.id" class="flex items-center gap-2 text-xs">
                    <span class="flex-1 truncate text-gray-600">{{ item.name }}</span>
                    <div class="w-16 bg-gray-200 rounded-full h-1 overflow-hidden shrink-0">
                      <div class="h-full rounded-full transition-all" :class="item.error ? 'bg-red-500' : 'bg-indigo-500'" :style="{ width: `${item.progress}%` }"/>
                    </div>
                    <span v-if="item.error" class="text-red-500 shrink-0">!</span>
                    <span v-else-if="item.progress < 100" class="text-gray-400 tabular-nums shrink-0">{{ item.progress }}%</span>
                    <span v-else class="text-green-600 shrink-0">✓</span>
                  </div>
                </div>

                <!-- File firmati caricati in questa categoria (esclusi i moduli generati, che restano a sinistra) -->
                <div v-if="signedFilesForCategory(cat.id).length > 0" class="border-t border-gray-200 divide-y divide-gray-100 bg-white/60">
                  <div
                    v-for="allegato in signedFilesForCategory(cat.id)"
                    :key="allegato.id"
                    class="flex items-center gap-2 px-3 py-2 text-xs"
                  >
                    <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    <span class="flex-1 text-gray-700 truncate">{{ allegato.nome_file }}</span>
                    <button @click="downloadAllegato(allegato.id)" class="text-indigo-500 hover:underline shrink-0">↓</button>
                    <button @click="deleteAllegato(allegato.id)" class="text-red-400 hover:text-red-600 shrink-0">✕</button>
                  </div>
                </div>
              </div>

            </div>
          </div>

          <!-- Riga "Altri Documenti" (senza categoria) -->
          <div class="rounded-xl border border-gray-200 bg-white p-4">
            <div class="flex items-center justify-between mb-3">
              <h4 class="text-sm font-semibold text-gray-700">Altri Documenti</h4>
              <span class="text-xs text-gray-400">{{ filesForCategory(null).length }} file · senza categoria</span>
            </div>
            <div
              class="rounded-lg border-2 border-dashed transition-all overflow-hidden"
              :class="tileDragOver['none'] ? 'border-gray-400 bg-gray-100 shadow-md' : 'border-gray-200 bg-gray-50/70 hover:bg-gray-100'"
              @dragover.prevent="tileDragOver['none'] = true"
              @dragleave.prevent="tileDragOver['none'] = false"
              @drop.prevent="handleTileDrop($event, null)"
            >
              <button
                type="button"
                class="w-full p-3 text-left flex items-center gap-2 cursor-pointer"
                @click="openTilePicker(null)"
              >
                <svg class="w-4 h-4 text-gray-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                </svg>
                <span class="text-xs text-gray-500">Trascina qui altri documenti o clicca per selezionarli</span>
              </button>

              <div v-if="queueForCategory(null).length > 0" class="px-3 pb-2 space-y-1">
                <div v-for="item in queueForCategory(null)" :key="item.id" class="flex items-center gap-2 text-xs">
                  <span class="flex-1 truncate text-gray-600">{{ item.name }}</span>
                  <div class="w-16 bg-gray-200 rounded-full h-1 overflow-hidden shrink-0">
                    <div class="h-full rounded-full transition-all" :class="item.error ? 'bg-red-500' : 'bg-gray-500'" :style="{ width: `${item.progress}%` }"/>
                  </div>
                  <span v-if="item.error" class="text-red-500 shrink-0">!</span>
                  <span v-else-if="item.progress < 100" class="text-gray-400 tabular-nums shrink-0">{{ item.progress }}%</span>
                  <span v-else class="text-green-600 shrink-0">✓</span>
                </div>
              </div>

              <div v-if="filesForCategory(null).length > 0" class="border-t border-gray-200 divide-y divide-gray-100 bg-white/60">
                <div
                  v-for="allegato in filesForCategory(null)"
                  :key="allegato.id"
                  class="flex items-center gap-2 px-3 py-2 text-xs"
                >
                  <svg class="w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                  </svg>
                  <span class="flex-1 text-gray-700 truncate">{{ allegato.nome_file }}</span>
                  <button @click="downloadAllegato(allegato.id)" class="text-indigo-500 hover:underline shrink-0">↓</button>
                  <button @click="deleteAllegato(allegato.id)" class="text-red-400 hover:text-red-600 shrink-0">✕</button>
                </div>
              </div>
            </div>
          </div>

        </div>
      </div>

      <!-- EMAIL -->
      <EmailSinistroPanel v-if="mostra('email')" :style="posto('email')" class="!mb-0" :pratica-id="props.pratica.id" :firme="firme" />

      <!-- WHATSAPP -->
      <PraticaChatPanel v-if="mostra('whatsapp')" :style="posto('whatsapp')" class="!mb-0" :pratica-id="props.pratica.id" />

    </div>

    <!-- Modulo dinamico modal -->
    <ModuleFormModal
      :show="moduleModalOpen"
      :pratica-id="pratica.id"
      :templates="activeModuleTemplates"
      :tutti="modalTutti"
      :pratica-modules="praticaModulesList"
      :field-dictionary="fieldDictionary"
      :cliente="pratica.cliente"
      :custom-fields="customFields"
      :custom-fields-schema="schema"
      :cliente-schema="pratica.tenant.settings?.cliente_custom_fields_schema ?? []"
      :compagnia="pratica.compagnia"
      :veicolo="pratica.veicolo"
      :apertura-sinistro="pratica.created_at"
      :shared-module-values="sharedModuleValues"
      @close="moduleModalOpen = false"
      @saved="onModuleSaved"
    />

    <AutomationConfirmModal
      :show="ispezioneAutomationConfirm.open"
      :automations="ispezioneAutomationConfirm.automations"
      @accept="onIspezioneConfirmAccept"
      @block-automations="onIspezioneConfirmBlockAutomations"
      @block-action="onIspezioneConfirmBlockAction"
    />

  </AuthenticatedLayout>
</template>

<script setup lang="ts">
import { ref, computed, reactive } from 'vue'
import { Link, useForm, router, usePage } from '@inertiajs/vue3'
import axios from 'axios'
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue'
import TastoIndietro from '@/Components/TastoIndietro.vue'
import { ritornoSinistro } from '@/ritornoSinistro'
import ModuleFormModal from '@/Components/ModuleFormModal.vue'
import AutomationConfirmModal, { type AutomationPlan } from '@/Components/AutomationConfirmModal.vue'
import PraticaChatPanel from '@/Components/Whatsapp/PraticaChatPanel.vue'
import EmailSinistroPanel from '@/Components/Pratiche/EmailSinistroPanel.vue'
import type { StatoFirme } from '@/Components/Email/GestioneFirme.vue'
import TagEditor from '@/Components/Pratiche/TagEditor.vue'
import type { PageProps } from '@/types'

// ----- Types -----
interface FieldSchema { name: string; label: string; type: 'text' | 'date' | 'number' | 'boolean' | 'select'; required?: boolean; options?: string[] }

interface ModuleTemplate {
  id: number
  name: string
  fields_schema: FieldSchema[]
  pdf_template_s3_key: string | null
  output_document_category_id: number | null
}

interface PraticaModule {
  id: number
  module_template_id: number
  values: Record<string, unknown>
}
interface ContattoInfo { id: number; nome: string; telefono?: string | null }
interface Ispezione {
  id: number
  perito_contatto_id: number | null
  carrozzeria_contatto_id: number | null
  stato: string
  perito_contatto: ContattoInfo | null
  carrozzeria_contatto: ContattoInfo | null
}
interface TenantStatus { id: number; name: string; color: string; is_closed?: boolean }
interface Nota { id: number; nota: string; user: { id: number; name: string } | null; created_at: string; updated_at?: string | null }
interface DocumentCategory { id: number; name: string; max_file_size_mb: number }
interface Allegato {
  id: number
  nome_file: string
  created_at: string
  document_category_id: number | null
  source: 'generato' | 'caricato'
  module_template_id: number | null
  category: { id: number; name: string } | null
}

interface Cliente { id: number; nome: string; telefono: string | null; email: string | null; custom_fields: Record<string, unknown> | null }
interface DictEntry { key: string; source_type: 'manual' | 'cliente' | 'pratica_field'; source_field: string | null }

interface Pratica {
  id: number
  numero?: string
  custom_fields: Record<string, string | boolean> | null
  shared_module_values: Record<string, unknown> | null
  data_prossimo_avviso: string | null
  tags: string[] | null
  created_at: string
  current_status: TenantStatus | null
  current_status_id: number | null
  compagnia: string | null
  conducente_nome: string | null
  conducente_telefono: string | null
  utente_creatore: { id: number; name: string; email: string } | null
  cliente: Cliente | null
  veicolo: { id: number; targa: string | null; marca: string | null; modello: string | null; telaio: string | null; data_immatricolazione?: string | null } | null
  tenant: { id: number; settings: { custom_fields_schema: FieldSchema[]; cliente_custom_fields_schema?: FieldSchema[] } | null; statuses: TenantStatus[] }
  note: Nota[]
  allegati: Allegato[]
  ispezioni: Ispezione[]
}

const props   = defineProps<{
  pratica: Pratica
  puoEliminare: boolean
  categorieRubrica: CategoriaRubrica[]
  firme: StatoFirme
  categories: DocumentCategory[]
  moduleTemplates: ModuleTemplate[]
  praticaModules: PraticaModule[]
  periti: ContattoInfo[]
  carrozzerie: ContattoInfo[]
  fieldDictionary: DictEntry[]
  tagUsati: string[]
  compagnie: string[]
  blocchi?: { chiave: string; visibile: boolean }[]
}>()

// Ordine e visibilità dei blocchi scelti dall'agenzia; senza dati: ordine della pagina, tutti visibili.
const ordineBlocchi = computed(() => new Map((props.blocchi ?? []).map((b, i) => [b.chiave, { i, visibile: b.visibile }])))
const mostra = (chiave: string) => ordineBlocchi.value.get(chiave)?.visibile ?? true
const posto  = (chiave: string) => {
  const b = ordineBlocchi.value.get(chiave)
  return b ? { order: b.i } : undefined
}

// Indietro: alla Board, alla tabella (con i filtri) o al cliente, a seconda di dove si era.
const ritorno = ritornoSinistro()
const page    = usePage<PageProps>()
const flash   = computed(() => page.props.flash)
const authUser = computed(() => page.props.auth.user)

// ----- Custom fields -----
const schema       = computed<FieldSchema[]>(() => props.pratica.tenant.settings?.custom_fields_schema ?? [])
const customFields = computed(() => props.pratica.custom_fields ?? {})

// ----- Note -----
const notaForm = useForm({ nota: '' })

function submitNota() {
  notaForm.post(route('pratiche.note.store', props.pratica.id), {
    preserveScroll: true,
    onSuccess: () => notaForm.reset(),
  })
}

const notaInModifica = ref<number | null>(null)
const modificaForm = useForm({ nota: '' })

function modificaNota(nota: Nota) {
  modificaForm.clearErrors()
  modificaForm.nota = nota.nota
  notaInModifica.value = nota.id
}

function salvaNota(id: number) {
  modificaForm.patch(route('pratiche.note.update', [props.pratica.id, id]), {
    preserveScroll: true,
    onSuccess: () => { notaInModifica.value = null },
  })
}

function deleteNota(id: number) {
  if (!confirm('Eliminare questa nota?')) return
  router.delete(route('pratiche.note.destroy', [props.pratica.id, id]), { preserveScroll: true })
}

function canDeleteNota(nota: Nota) {
  return nota.user?.id === authUser.value.id || authUser.value.role === 'tenant-admin'
}

// ----- Ispezione / Perito -----
const ispezione = computed<Ispezione | null>(() => props.pratica.ispezioni?.[0] ?? null)

const ispezioneForm = useForm({
  perito_contatto_id: ispezione.value?.perito_contatto_id ?? null as number | null,
  carrozzeria_contatto_id: ispezione.value?.carrozzeria_contatto_id ?? null as number | null,
})

type AutomationSummary = AutomationPlan
const ispezioneAutomationConfirm = reactive({
  open: false,
  automations: [] as AutomationSummary[],
})

function saveIspezione() {
  ispezioneForm.post(route('ispezioni.store', props.pratica.id), { preserveScroll: true })
}

function onIspezioneConfirmAccept() {
  ispezioneAutomationConfirm.open = false
}
function onIspezioneConfirmBlockAutomations() {
  ispezioneAutomationConfirm.open = false
}
function onIspezioneConfirmBlockAction() {
  ispezioneAutomationConfirm.open = false
}

// ----- Moduli dinamici -----
const moduleModalOpen       = ref(false)
const activeModuleTemplates = ref<ModuleTemplate[]>([])

// Copia locale aggiornabile: props.praticaModules resta la snapshot del
// caricamento pagina, ma salvataggi/generazioni fatti via axios (senza
// visita Inertia) devono riflettersi subito qui per permettere di riaprire
// "Compila Modulo"/"Rigenera" nella stessa sessione con i valori più recenti.
const praticaModulesList = ref<PraticaModule[]>([...props.praticaModules])

// Cache condivisa tra i moduli della stessa pratica (es. "telefono" compilato
// in un modulo si ritrova già pronto negli altri) — aggiornata dal backend a
// ogni salvataggio/generazione, vedi PraticaModuleController.
const sharedModuleValues = ref<Record<string, unknown>>({ ...(props.pratica.shared_module_values ?? {}) })

const recompileMsg = reactive<Record<number, string | null>>({})

const moduliConPdf = computed(() => props.moduleTemplates.filter(t => t.pdf_template_s3_key))
const moduliGenerati = computed(() => moduliConPdf.value.filter(t => latestGeneratedAllegato(t.id)).length)
const modalTutti = ref(false)

function openTuttiModal() {
  activeModuleTemplates.value = moduliConPdf.value
  modalTutti.value = true
  moduleModalOpen.value = true
}

function openGenerateModal(tpl: ModuleTemplate) {
  modalTutti.value = false
  activeModuleTemplates.value = [tpl]
  moduleModalOpen.value = true
}

function draftModule(templateId: number): PraticaModule | null {
  return praticaModulesList.value.find(m => m.module_template_id === templateId) ?? null
}

function onModuleSaved(
  module: PraticaModule,
  allegato: Allegato | null,
  warning: string | null,
  updatedSharedValues: Record<string, unknown>
) {
  const i = praticaModulesList.value.findIndex(m => m.module_template_id === module.module_template_id)
  if (i === -1) {
    praticaModulesList.value.push(module)
  } else {
    praticaModulesList.value[i] = module
  }

  sharedModuleValues.value = { ...updatedSharedValues }

  if (allegato) {
    allegatiList.value.push(allegato)
  }

  if (!warning) {
    moduleModalOpen.value = false
    if (!allegato) {
      // Salvataggio bozza (nessun PDF generato): feedback discreto e temporaneo.
      recompileMsg[module.module_template_id] = '✓ Bozza salvata'
      setTimeout(() => { recompileMsg[module.module_template_id] = null }, 4000)
    }
  }
}

function rigenera(templateId: number) {
  const tpl = props.moduleTemplates.find(t => t.id === templateId)
  if (tpl) openGenerateModal(tpl)
}

// ----- Allegati -----
const allegatiList = ref<Allegato[]>([...props.pratica.allegati])

// Per-riga drag state keyed by category id o 'none'
const tileDragOver   = reactive<Record<string | number, boolean>>({})
const tileFileInput  = ref<HTMLInputElement | null>(null)
const activeCatId    = ref<number | null>(null)

interface UploadItem { id: number; name: string; progress: number; error: boolean; categoryId: number | null }
const uploadQueue = ref<UploadItem[]>([])
let _uid = 0

function filesForCategory(catId: number | null): Allegato[] {
  return allegatiList.value.filter(a => a.document_category_id === catId)
}

// Solo i file caricati manualmente (il firmato dal cliente) — i moduli generati
// restano visibili/scaricabili solo a sinistra, accanto al pulsante "Compila Modulo".
function signedFilesForCategory(catId: number): Allegato[] {
  return filesForCategory(catId).filter(a => a.source === 'caricato')
}

function queueForCategory(catId: number | null): UploadItem[] {
  return uploadQueue.value.filter(q => q.categoryId === catId)
}

function templatesForCategory(catId: number): ModuleTemplate[] {
  return props.moduleTemplates.filter(t => t.output_document_category_id === catId)
}

function latestGeneratedAllegato(templateId: number): Allegato | null {
  const matches = allegatiList.value
    .filter(a => a.source === 'generato' && a.module_template_id === templateId)
    .sort((a, b) => new Date(b.created_at).getTime() - new Date(a.created_at).getTime())
  return matches[0] ?? null
}

function isRowSigned(catId: number): boolean {
  return filesForCategory(catId).some(a => a.source === 'caricato')
}

function openTilePicker(catId: number | null) {
  activeCatId.value = catId
  tileFileInput.value?.click()
}

function handleTileFileInput(e: Event) {
  Array.from((e.target as HTMLInputElement).files ?? []).forEach(f => uploadFile(f, activeCatId.value))
  if (tileFileInput.value) tileFileInput.value.value = ''
}

function handleTileDrop(e: DragEvent, catId: number | null) {
  tileDragOver[catId ?? 'none'] = false
  Array.from(e.dataTransfer?.files ?? []).forEach(f => uploadFile(f, catId))
}

async function uploadFile(file: File, categoryId: number | null) {
  const item: UploadItem = { id: ++_uid, name: file.name, progress: 0, error: false, categoryId }
  uploadQueue.value.push(item)

  const data = new FormData()
  data.append('file', file)
  if (categoryId !== null) data.append('document_category_id', String(categoryId))

  try {
    const resp = await axios.post<{ allegato: Allegato }>(
      route('allegati.store', props.pratica.id),
      data,
      { onUploadProgress: (e) => { item.progress = e.total ? Math.round((e.loaded * 100) / e.total) : 50 } }
    )
    item.progress = 100
    allegatiList.value.push(resp.data.allegato)
  } catch (err: unknown) {
    item.error = true
    const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message
    if (msg) alert(msg)
  }
}

async function downloadAllegato(id: number) {
  const resp = await axios.get<{ url: string }>(route('allegati.download', id))
  window.open(resp.data.url, '_blank')
}

function deleteAllegato(id: number) {
  if (!confirm('Eliminare questo allegato?')) return
  router.delete(route('allegati.web.destroy', id), {
    preserveScroll: true,
    onSuccess: () => { allegatiList.value = allegatiList.value.filter(a => a.id !== id) },
  })
}

// ----- Helpers -----
function formatDate(iso: string | null): string {
  if (!iso) return '—'
  return new Date(iso).toLocaleDateString('it-IT')
}
function formatDatetime(iso: string): string {
  return new Date(iso).toLocaleString('it-IT', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}
function isOverdue(iso: string | null): boolean {
  if (!iso) return false
  return new Date(iso) < new Date()
}
function initials(name?: string | null): string {
  if (!name) return '?'
  return name.split(' ').slice(0, 2).map(p => p[0]).join('').toUpperCase()
}

// ── Prossimo avviso modificabile ────────────────────────────────────────────
const oggiIso = new Date().toISOString().slice(0, 10)
const traGiorni = (g: number) => { const d = new Date(); d.setDate(d.getDate() + g); return d.toISOString().slice(0, 10) }
const puoModificareAvviso = computed(() => usePage<PageProps>().props.auth.user.role !== 'external')
const avviso = reactive({ aperto: false, form: useForm({ data_prossimo_avviso: '' as string }) })
function apriAvviso() {
  if (!puoModificareAvviso.value) return
  avviso.form.data_prossimo_avviso = props.pratica.data_prossimo_avviso?.slice(0, 10) ?? traGiorni(7)
  avviso.form.clearErrors()
  avviso.aperto = true
}
function salvaAvviso() {
  avviso.form
    .transform((d) => ({ data_prossimo_avviso: d.data_prossimo_avviso || null }))
    .patch(route('pratiche.update-avviso', props.pratica.id), { preserveScroll: true, onSuccess: () => { avviso.aperto = false } })
}

// ----- Compagnia -----
const compagniaAperta = ref(false)
// La lista dell'agenzia, più la compagnia già scritta sul sinistro se non c'è (così non si perde).
const compagnieScelta = computed(() => {
  const lista = props.compagnie ?? []
  const attuale = props.pratica.compagnia
  return attuale && !lista.includes(attuale) ? [attuale, ...lista] : lista
})
function salvaCompagnia(valore: string) {
  compagniaAperta.value = false
  router.patch(route('pratiche.update-compagnia', props.pratica.id), { compagnia: valore || null }, { preserveScroll: true })
}

function eliminaSinistro() {
  if (!confirm(`Eliminare definitivamente il sinistro ${props.pratica.numero ?? '#' + props.pratica.id} con note, sopralluoghi e allegati? Non si può annullare.`)) return
  router.delete(route('pratiche.destroy', props.pratica.id))
}

// ── Contatti della rubrica per categoria ──────────────────────────────────────
interface ContattoRubrica { id: number; nome: string; email: string | null; telefono: string | null }
interface CategoriaRubrica { tag: string; contatti: ContattoRubrica[] }
const contattiSinistro = ref<Record<string, number>>({ ...((props.pratica as any).contatti ?? {}) })
const contattiSalvati = ref(false)
const contattoScelto = (c: CategoriaRubrica) => c.contatti.find((u) => u.id === contattiSinistro.value[c.tag]) ?? null
async function scegliContatto(tag: string, valore: string) {
  const nuovi = { ...contattiSinistro.value }
  if (valore) nuovi[tag] = Number(valore)
  else delete nuovi[tag]
  contattiSinistro.value = nuovi
  contattiSalvati.value = false
  await axios.patch(route('pratiche.update-contatti', props.pratica.id), { contatti: nuovi })
  contattiSalvati.value = true
  setTimeout(() => { contattiSalvati.value = false }, 2000)
}
</script>
