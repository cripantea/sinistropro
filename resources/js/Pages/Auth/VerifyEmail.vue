<script setup lang="ts">
import { computed } from 'vue'
import GuestLayout from '@/Layouts/GuestLayout.vue'
import { Head, Link, useForm } from '@inertiajs/vue3'

const props = defineProps<{
  status?: string
}>()

const form = useForm({})

const submit = () => {
  form.post(route('verification.send'))
}

const verificationLinkSent = computed(() => props.status === 'verification-link-sent')
</script>

<template>
  <GuestLayout>
    <Head title="Conferma la tua email — SinistroPro" />

    <h1 class="text-xl font-bold text-gray-900">Conferma la tua email</h1>
    <p class="text-gray-500 text-sm mt-1">
      Ti abbiamo mandato un'email con un link: aprilo per confermare l'indirizzo e iniziare.
      Non la trovi? Guarda nello spam oppure fattene mandare un'altra.
    </p>

    <div v-if="verificationLinkSent" class="mt-5 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg px-4 py-3">
      Ti abbiamo mandato un nuovo link all'indirizzo che hai usato per registrarti.
    </div>

    <form @submit.prevent="submit" class="mt-6">
      <button
        type="submit"
        :disabled="form.processing"
        class="w-full bg-indigo-600 text-white text-sm font-semibold py-2.5 rounded-lg hover:bg-indigo-700 transition disabled:opacity-60 flex items-center justify-center gap-2"
      >
        {{ form.processing ? 'Invio in corso…' : 'Mandami di nuovo il link' }}
      </button>
    </form>

    <p class="text-sm text-gray-500 text-center mt-6">
      <Link :href="route('logout')" method="post" as="button" class="font-medium text-gray-600 underline underline-offset-2 hover:text-gray-900">
        Esci
      </Link>
    </p>
  </GuestLayout>
</template>
