<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Satz from '../../Komponenten/Satz.vue';

const props = defineProps({ token: String, email: String });
const form = useForm({});
</script>

<template>
    <Head :title="$t('E-Mail-Adresse bestätigen')" />
    <template v-if="email">
        <h1>{{ $t('E-Mail-Adresse bestätigen') }}</h1>
        <p class="umbruch"><Satz :text="$t('Ab jetzt meldest du dich mit :email an.')"><template #email><strong>{{ email }}</strong></template></Satz></p>
        <form class="stapel" @submit.prevent="form.post(`/email-bestaetigen/${props.token}`)">
            <button class="knopf haupt" :disabled="form.processing">{{ $t('Adresse bestätigen') }}</button>
        </form>
    </template>
    <template v-else>
        <h1>{{ $t('Link ungültig') }}</h1>
        <p>{{ $t('Der Link ist abgelaufen oder wurde schon benutzt. Einen neuen bekommst du unter Einstellungen bei deiner E-Mail-Adresse.') }}</p>
        <Link href="/" class="klein">{{ $t('Zur Anwendung') }}</Link>
    </template>
</template>
