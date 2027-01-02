<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Seitenkopf from '../Komponenten/Seitenkopf.vue';
import Symbol from '../Komponenten/Symbol.vue';

defineProps({ monat: String, jahr: String, arten: Array, vorschau: Array, ohneMonat: Array, ohneBetrag: Array });
</script>

<template>
    <Head :title="$t('Kosten')" />
    <div class="schmal">
        <Seitenkopf :titel="$t('Kosten')" />
        <section v-if="!arten.length" class="karte">
            <h2>{{ $t('Noch keine Kosten') }}</h2>
            <p class="gedaempft">{{ $t('Sobald bei einem laufenden Vertrag ein Betrag eingetragen ist, siehst du hier, was er kostet.') }}</p>
            <div><Link href="/vertraege" class="knopf">{{ $t('Zu den Verträgen') }}</Link></div>
        </section>
        <template v-else>
            <div class="kennzahlen zwei">
                <section class="karte"><h2>{{ $t('Im Monatsschnitt') }}</h2><strong>{{ monat }}</strong></section>
                <section class="karte"><h2>{{ $t('Im Jahr') }}</h2><strong>{{ jahr }}</strong></section>
            </div>

            <section class="karte liste">
                <div class="listenkopf"><h2>{{ $t('Nach Vertragsart') }}</h2></div>
                <div v-for="a in arten" :key="a.art" class="kostenart">
                    <span class="symbolfeld"><Symbol :name="a.art" /></span>
                    <div>
                        <div>{{ a.titel }} <span class="klein gedaempft ganz">{{ a.anzahl === 1 ? $t('1 Vertrag') : $t(':anzahl Verträge', { anzahl: a.anzahl }) }}</span></div>
                        <progress max="100" :value="a.anteil" :aria-label="$t('Anteil von :titel', { titel: a.titel })">{{ a.anteil }} %</progress>
                    </div>
                    <div class="zahl">{{ a.monat }}<div class="klein gedaempft">{{ $t(':jahr im Jahr', { jahr: a.jahr }) }}</div></div>
                </div>
            </section>

            <section class="karte liste">
                <div class="listenkopf">
                    <div>
                        <h2>{{ $t('Die nächsten zwölf Monate') }}</h2>
                        <p class="klein gedaempft">{{ $t('Geschätzt aus dem Vertragsbeginn. Wann genau abgebucht wird, bestimmt der Anbieter.') }}</p>
                    </div>
                </div>
                <div v-for="m in vorschau" :key="m.titel" class="zahlmonat">
                    <div>{{ m.titel }}<div v-if="m.besondere.length" class="klein gedaempft">{{ m.besondere.join(', ') }}</div></div>
                    <div class="zahl">{{ m.summe }}</div>
                </div>
                <p v-if="ohneMonat.length" class="listenteil klein gedaempft">{{ $t('Nicht enthalten, weil der Vertragsbeginn fehlt: :namen', { namen: ohneMonat.join(', ') }) }}</p>
            </section>
        </template>
        <p v-if="ohneBetrag.length" class="klein gedaempft">
            {{ $t('Ohne Betrag:') }} <template v-for="(v, i) in ohneBetrag" :key="v.id">{{ i ? ', ' : '' }}<Link :href="`/vertraege/${v.id}/bearbeiten`">{{ v.name }}</Link></template>
        </p>
    </div>
</template>
