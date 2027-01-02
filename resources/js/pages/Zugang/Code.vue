<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { nextTick, ref } from 'vue';
import Feld from '../../Komponenten/Feld.vue';

const ersatz = ref(false);
const form = useForm({ code: '' });
const formular = ref(null);
const fokus = async () => {
    await nextTick();
    formular.value?.querySelector('input').focus();
};
const senden = () => form.post('/anmelden/code', { onError: () => { form.reset(); fokus(); } });
const wechseln = () => {
    ersatz.value = !ersatz.value;
    form.reset();
    form.clearErrors();
    fokus();
};
</script>

<template>
    <Head :title="$t('Code eingeben')" />
    <h1>{{ $t('Code eingeben') }}</h1>
    <p class="gedaempft">{{ ersatz ? $t('Jeder Ersatzcode gilt einmal.') : $t('Öffne deine Authenticator-App und gib den sechsstelligen Code ein.') }}</p>
    <form ref="formular" class="stapel" @submit.prevent="senden">
        <Feld v-if="ersatz" key="ersatz" v-model="form.code" :label="$t('Ersatzcode')" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="20" required :fehler="form.errors.code" />
        <Feld v-else key="code" v-model="form.code" :label="$t('Code')" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus :fehler="form.errors.code" />
        <button class="knopf haupt" :disabled="form.processing">{{ $t('Anmelden') }}</button>
        <button type="button" class="knopf" @click="wechseln">{{ ersatz ? $t('Code aus der App verwenden') : $t('Ersatzcode verwenden') }}</button>
    </form>
    <Link href="/anmelden" class="klein">{{ $t('Zurück zur Anmeldung') }}</Link>
</template>
