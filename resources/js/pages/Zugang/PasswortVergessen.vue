<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Feld from '../../Komponenten/Feld.vue';

const form = useForm({ email: '' });
</script>

<template>
    <Head title="Passwort vergessen" />
    <h1>Passwort vergessen</h1>
    <p class="gedaempft">Du bekommst einen Link, über den du ein neues Passwort festlegst.</p>
    <form class="stapel" @submit.prevent="form.post('/passwort-vergessen')">
        <Feld v-model="form.email" label="E-Mail-Adresse" type="email" autocomplete="username" required :fehler="form.errors.email" />
        <button class="knopf haupt" :disabled="form.processing">Link senden</button>
    </form>
    <Link href="/anmelden" class="klein">Zurück zur Anmeldung</Link>
</template>
