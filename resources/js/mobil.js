import { ref } from 'vue';

// Dieselbe Grenze wie in app.css. Nur für Stellen, an denen das Smartphone andere Bausteine braucht, sonst genügt CSS.
const abfrage = window.matchMedia('(max-width: 760px)');

export const mobil = ref(abfrage.matches);
abfrage.addEventListener('change', (e) => (mobil.value = e.matches));
