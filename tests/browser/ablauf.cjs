// Browser-Test gegen eine laufende, frisch eingerichtete Installation:
//   EINLADUNG=http://… node tests/browser/ablauf.cjs   (BILDER=ordner speichert Bildschirmfotos)
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

const link = process.env.EINLADUNG;
const basis = new URL(link).origin;
const passwort = 'Test-Passwort-123';

(async () => {
    const browser = await chromium.launch();
    const fehler = [];
    const neu = async (optionen = {}) => {
        const kontext = await browser.newContext({ viewport: { width: 1280, height: 900 }, ...optionen });
        kontext.setDefaultTimeout(8000);
        const seite = await kontext.newPage();
        seite.on('console', (m) => m.type() === 'error' && !m.text().includes('404') && fehler.push(m.text()));
        seite.on('pageerror', (e) => fehler.push(e.message));
        return seite;
    };
    const bild = (seite, name) => process.env.BILDER && seite.screenshot({ path: `${process.env.BILDER}/${name}.png`, fullPage: true });

    const kim = await neu();
    await kim.goto(link);
    await kim.getByLabel('Dein Name').fill('Kim');
    await kim.getByLabel('Passwort', { exact: true }).fill(passwort);
    await kim.getByLabel('Passwort wiederholen').fill('anders-geschrieben');
    await bild(kim, 'einladung');
    await kim.getByRole('button', { name: 'Zugang einrichten' }).click();
    await kim.getByText('Die Wiederholung stimmt nicht überein.').waitFor();
    await kim.getByLabel('Passwort', { exact: true }).fill(passwort);
    await kim.getByLabel('Passwort wiederholen').fill(passwort);
    await kim.getByRole('button', { name: 'Zugang einrichten' }).click();
    await kim.getByRole('heading', { name: 'Hallo Kim' }).waitFor();
    await bild(kim, 'uebersicht');

    await kim.getByRole('link', { name: 'Einstellungen' }).click();
    await kim.getByLabel('E-Mail-Adresse', { exact: true }).fill('noa@example.test');
    await kim.getByRole('button', { name: 'Einladen' }).click();
    const zweiterLink = await kim.getByLabel('Einladungslink').inputValue();
    await bild(kim, 'einstellungen');

    const noa = await neu({ viewport: { width: 390, height: 844 } });
    await noa.goto(zweiterLink);
    await noa.getByLabel('Dein Name').fill('Noa');
    await noa.getByLabel('Passwort', { exact: true }).fill(passwort);
    await noa.getByLabel('Passwort wiederholen').fill(passwort);
    await noa.getByRole('button', { name: 'Zugang einrichten' }).click();
    await noa.getByRole('heading', { name: 'Hallo Noa' }).waitFor();
    await noa.getByRole('link', { name: 'Einstellungen' }).click();
    await noa.getByRole('heading', { name: 'Personen im Haushalt' }).waitFor();
    assert.equal(await noa.getByRole('heading', { name: 'Person einladen' }).count(), 0, 'Mitglieder dürfen nicht einladen');
    await noa.getByRole('button', { name: 'Hell', exact: true }).click();
    await noa.waitForFunction(() => document.documentElement.dataset.darstellung === 'hell');
    const breite = await noa.evaluate(() => document.documentElement.scrollWidth);
    assert.ok(breite <= 390, `Seite ist auf dem Smartphone ${breite} px breit`);
    await bild(noa, 'mobil');

    // Letzter Verwalter bleibt, entfernte Personen verlieren den Zugang sofort
    await kim.reload();
    const person = (name) => kim.locator('.person', { hasText: name });
    await person('Kim').getByRole('button', { name: 'Zum Mitglied machen' }).click();
    await kim.getByText('Mindestens ein Verwalter muss bleiben.').waitFor();
    await person('Noa').getByRole('button', { name: 'Entfernen' }).click();
    await person('Noa').getByRole('button', { name: 'Zugang wirklich entfernen' }).click();
    await person('Noa').waitFor({ state: 'detached' });
    await noa.goto(`${basis}/`);
    await noa.getByText('Dein Zugang zu diesem Haushalt wurde entfernt.').waitFor();

    await kim.getByRole('button', { name: 'Abmelden' }).click();
    await kim.getByRole('heading', { name: 'Anmelden' }).waitFor();
    await kim.getByLabel('E-Mail-Adresse').fill('KIM@example.test');
    await kim.getByLabel('Passwort', { exact: true }).fill(passwort);
    await bild(kim, 'anmelden');
    await kim.getByRole('button', { name: 'Anmelden' }).click();
    await kim.getByRole('heading', { name: 'Hallo Kim' }).waitFor();

    await kim.goto(`${basis}/gibt-es-nicht`);
    await kim.getByRole('heading', { name: 'Nicht gefunden' }).waitFor();

    assert.deepEqual(fehler, [], 'Fehler in der Browserkonsole');
    await browser.close();
    console.log('Browser-Test bestanden');
})().catch((e) => {
    console.error(e);
    process.exit(1);
});
