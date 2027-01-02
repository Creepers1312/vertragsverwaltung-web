// Der deutsche Text ist zugleich der Schlüssel. Andere Sprachen stehen in lang/<Sprache>.json und werden erst bei Bedarf geladen.
const dateien = import.meta.glob(['../../lang/*.json', '!../../lang/de.json'], { import: 'default' });
let geladen = 'de';
let texte = {};

export const laden = async (sprache = 'de') => {
    if (sprache === geladen) return;
    texte = (await dateien[`../../lang/${sprache}.json`]?.()) ?? {};
    geladen = document.documentElement.lang = sprache;
};

/** Übersetzt einen Text. Platzhalter wie in Laravel: t('Hallo :name', { name }) */
export const t = (text, werte = {}) => (texte[text] ?? text).replace(/:([a-z]+)/gi, (ganz, name) => (Object.hasOwn(werte, name) ? werte[name] : ganz));
