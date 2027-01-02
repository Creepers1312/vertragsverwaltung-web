<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({ token: String, email: String });
const form = useForm({});
</script>

<template>
    <Head title="E-Mail-Adresse bestätigen" />
    <template v-if="email">
        <h1>E-Mail-Adresse bestätigen</h1>
        <p class="umbruch">Ab jetzt meldest du dich mit <strong>{{ email }}</strong> an.</p>
        <form class="stapel" @submit.prevent="form.post(`/email-bestaetigen/${props.token}`)">
            <button class="knopf haupt" :disabled="form.processing">Adresse bestätigen</button>
        </form>
    </template>
    <template v-else>
        <h1>Link ungültig</h1>
        <p>Der Link ist abgelaufen oder wurde schon benutzt. Einen neuen bekommst du unter Einstellungen bei deiner E-Mail-Adresse.</p>
        <Link href="/" class="klein">Zur Anwendung</Link>
    </template>
</template>
