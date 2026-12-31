<script setup>
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import Feld from '../Komponenten/Feld.vue';

defineProps({ personen: Array, einladungen: Array, einladungslink: String, mailAktiv: Boolean });
const page = usePage();
const ich = page.props.ich;
const behalten = { preserveScroll: true };

const profil = useForm({ name: ich.name });
const passwort = useForm({ aktuell: '', password: '', password_confirmation: '' });
const haushalt = useForm({ name: page.props.haushalt.name });
const einladung = useForm({ email: '', rolle: 'mitglied' });
const darstellungen = { dunkel: 'Dunkel', hell: 'Hell', system: 'Wie im Gerät' };
const rollen = { verwalter: 'Verwalter', mitglied: 'Mitglied' };

// Entfernen braucht einen zweiten Klick an derselben Stelle
const zuEntfernen = ref(null);
const entfernen = (id) => router.delete(`/personen/${id}`, { ...behalten, onFinish: () => (zuEntfernen.value = null) });
const kopiert = ref(false);
const kopieren = async (link) => {
    await navigator.clipboard.writeText(link);
    kopiert.value = true;
};
</script>

<template>
    <Head title="Einstellungen" />
    <h1>Einstellungen</h1>
    <div class="spalten">
        <section class="karte">
            <h2>Dein Konto</h2>
            <form class="stapel" @submit.prevent="profil.put('/einstellungen/profil', behalten)">
                <Feld v-model="profil.name" label="Name" autocomplete="name" required maxlength="100" :fehler="profil.errors.name" />
                <p class="klein gedaempft">Angemeldet mit {{ page.props.ich.email }}</p>
                <div><button class="knopf" :disabled="profil.processing">Name speichern</button></div>
            </form>
        </section>

        <section class="karte">
            <h2>Darstellung</h2>
            <p class="gedaempft">Gilt nur für dich.</p>
            <div class="reihe" role="group" aria-label="Darstellung">
                <button v-for="(text, wert) in darstellungen" :key="wert" type="button" class="knopf" :class="{ an: page.props.ich.darstellung === wert }" :aria-pressed="page.props.ich.darstellung === wert" @click="router.put('/einstellungen/darstellung', { darstellung: wert }, behalten)">{{ text }}</button>
            </div>
        </section>

        <section class="karte">
            <h2>Passwort ändern</h2>
            <form class="stapel" @submit.prevent="passwort.put('/einstellungen/passwort', { ...behalten, onSuccess: () => passwort.reset() })">
                <input type="email" autocomplete="username" :value="page.props.ich.email" hidden />
                <Feld v-model="passwort.aktuell" label="Bisheriges Passwort" type="password" autocomplete="current-password" required :fehler="passwort.errors.aktuell" />
                <Feld v-model="passwort.password" label="Neues Passwort" type="password" autocomplete="new-password" required hilfe="Mindestens 10 Zeichen" :fehler="passwort.errors.password" />
                <Feld v-model="passwort.password_confirmation" label="Neues Passwort wiederholen" type="password" autocomplete="new-password" required />
                <div><button class="knopf" :disabled="passwort.processing">Passwort ändern</button></div>
            </form>
        </section>

        <section class="karte">
            <h2>Personen im Haushalt</h2>
            <p v-if="page.props.errors.personen" class="fehler" role="alert">{{ page.props.errors.personen }}</p>
            <div v-for="p in personen" :key="p.id" class="person">
                <div>
                    <div>{{ p.name }}<span v-if="p.ich" class="gedaempft"> (du)</span> <span class="marke">{{ rollen[p.rolle] }}</span></div>
                    <div v-if="p.email" class="klein gedaempft">{{ p.email }}</div>
                </div>
                <div v-if="page.props.haushalt.verwalter" class="reihe">
                    <template v-if="zuEntfernen === p.id">
                        <button type="button" class="knopf" @click="entfernen(p.id)">Zugang wirklich entfernen</button>
                        <button type="button" class="knopf" @click="zuEntfernen = null">Abbrechen</button>
                    </template>
                    <template v-else>
                        <button type="button" class="knopf" @click="router.put(`/personen/${p.id}`, { rolle: p.rolle === 'verwalter' ? 'mitglied' : 'verwalter' }, behalten)">{{ p.rolle === 'verwalter' ? 'Zum Mitglied machen' : 'Zum Verwalter machen' }}</button>
                        <button type="button" class="knopf" @click="zuEntfernen = p.id">Entfernen</button>
                    </template>
                </div>
            </div>
            <div v-for="e in einladungen" :key="`e${e.id}`" class="person">
                <div>
                    <div>{{ e.email }}</div>
                    <div class="klein gedaempft">Eingeladen als {{ rollen[e.rolle] }}, {{ e.abgelaufen ? 'abgelaufen am' : 'gültig bis' }} {{ e.gueltigBis }}</div>
                </div>
                <button type="button" class="knopf" @click="router.delete(`/personen/einladungen/${e.id}`, behalten)">Zurückziehen</button>
            </div>
        </section>

        <template v-if="page.props.haushalt.verwalter">
            <section class="karte">
                <h2>Person einladen</h2>
                <p class="gedaempft">{{ mailAktiv ? 'Die Einladung kommt per E-Mail. Du kannst den Link auch selbst weitergeben.' : 'Es ist kein Mailserver eingestellt. Gib den Link nach dem Erstellen selbst weiter.' }}</p>
                <form class="stapel" @submit.prevent="einladung.post('/personen/einladungen', { ...behalten, onSuccess: () => { einladung.reset(); kopiert = false; } })">
                    <Feld v-model="einladung.email" label="E-Mail-Adresse" type="email" autocomplete="off" required :fehler="einladung.errors.email" />
                    <div class="feld">
                        <label for="rolle">Rolle</label>
                        <select id="rolle" v-model="einladung.rolle"><option value="mitglied">Mitglied</option><option value="verwalter">Verwalter, darf Personen einladen</option></select>
                    </div>
                    <div><button class="knopf haupt" :disabled="einladung.processing">Einladen</button></div>
                </form>
                <template v-if="einladungslink">
                    <Feld :model-value="einladungslink" label="Einladungslink" readonly hilfe="Er wird nur jetzt angezeigt und gilt 7 Tage." @focus="$event.target.select()" />
                    <div><button type="button" class="knopf" @click="kopieren(einladungslink)">{{ kopiert ? 'Kopiert' : 'Link kopieren' }}</button></div>
                </template>
            </section>

            <section class="karte">
                <h2>Haushalt</h2>
                <form class="stapel" @submit.prevent="haushalt.put('/haushalt', behalten)">
                    <Feld v-model="haushalt.name" label="Name des Haushalts" required maxlength="100" :fehler="haushalt.errors.name" />
                    <div><button class="knopf" :disabled="haushalt.processing">Name speichern</button></div>
                </form>
            </section>
        </template>
    </div>
</template>
