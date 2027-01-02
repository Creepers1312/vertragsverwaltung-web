// Browser-Test gegen eine laufende, frisch eingerichtete Installation:
//   EINLADUNG=http://… node tests/browser/ablauf.cjs   (BILDER=ordner speichert Bildschirmfotos)
const assert = require('node:assert/strict');
const { createHmac } = require('node:crypto');
const { chromium } = require('playwright');

const link = process.env.EINLADUNG;
const basis = new URL(link).origin;
const passwort = 'Test-Passwort-123';

// Code wie aus einer Authenticator-App, versatz 1 ist der nächste
const totp = (schluessel, versatz = 0) => {
    const bits = [...schluessel.replace(/\s/g, '')].map((z) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(z).toString(2).padStart(5, '0')).join('');
    const zaehler = Buffer.alloc(8);
    zaehler.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000) + versatz));
    const summe = createHmac('sha1', Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)))).update(zaehler).digest();
    return String((summe.readUInt32BE(summe[19] & 15) & 0x7fffffff) % 1e6).padStart(6, '0');
};

(async () => {
    const browser = await chromium.launch();
    const fehler = [];
    const neu = async (optionen = {}) => {
        const kontext = await browser.newContext({ viewport: { width: 1280, height: 900 }, locale: 'de-DE', ...optionen });
        kontext.setDefaultTimeout(8000);
        const seite = await kontext.newPage();
        // 404 prüft der Test selbst, mit 409 lädt Inertia die Seite nach dem Wechsel der Sprache neu
        seite.on('console', (m) => m.type() === 'error' && !/404|409/.test(m.text()) && fehler.push(m.text()));
        seite.on('pageerror', (e) => fehler.push(e.message));
        return seite;
    };
    const bild = (seite, name) => process.env.BILDER && seite.screenshot({ path: `${process.env.BILDER}/${name}.png`, fullPage: true });

    // Ganz im Bild, auch nachdem gescrollt wurde, und von nichts verdeckt
    const sichtbar = async (ort, was) => {
        await ort.page().evaluate(() => window.scrollTo(0, document.body.scrollHeight));
        const frei = await ort.evaluate((e) => {
            const r = e.getBoundingClientRect();
            const oben = document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2);
            return r.top >= 0 && r.bottom <= innerHeight && (e.contains(oben) || oben?.contains(e));
        });
        assert.ok(frei, `${was} ist nach dem Scrollen nicht erreichbar`);
    };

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
    await kim.getByRole('button', { name: 'Name: Ändern' }).click();
    await kim.getByLabel('Name', { exact: true }).fill('Kim M.');
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByText('Dein Name ist gespeichert.').waitFor();
    await kim.getByRole('link', { name: 'Benachrichtigungen' }).click();
    await kim.getByRole('button', { name: 'Vor einer Frist: Ändern' }).click();
    await kim.getByLabel('14 Tage').check();
    await kim.getByLabel('60 Tage').uncheck();
    await bild(kim, 'erinnerungen');
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByText('30 Tage, 14 Tage, 7 Tage, 1 Tag vorher').waitFor();
    await kim.getByRole('button', { name: 'Aus', exact: true }).click();
    await kim.locator('button[aria-pressed=true]', { hasText: 'Aus' }).waitFor();
    await kim.getByLabel('Uhrzeit').selectOption('18 Uhr');
    await kim.getByText('Deine Benachrichtigungen sind gespeichert.').first().waitFor();

    // Mailserver, in der Verwaltung: eintragen, ein nicht erreichbarer wird beim Testen erklärt, wieder ausschalten
    await kim.getByRole('link', { name: 'Mailserver eintragen' }).click();
    await kim.getByRole('button', { name: 'Mailserver: Einrichten' }).click();
    await kim.getByLabel('Mailserver', { exact: true }).fill('mail.invalid');
    await kim.getByLabel('Verschlüsselung').selectOption('SSL/TLS (Port 465)');
    assert.equal(await kim.getByLabel('Port', { exact: true }).inputValue(), '465');
    await kim.getByLabel('Benutzer', { exact: true }).fill('post@example.test');
    await kim.getByLabel('Passwort am Mailserver').fill('geheim');
    await kim.getByLabel('Absenderadresse').fill('post@example.test');
    await kim.getByLabel('Dein Passwort').fill(passwort);
    await bild(kim, 'mailserver');
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByText('Der Mailserver ist gespeichert.').waitFor();
    await kim.getByRole('button', { name: 'Test-E-Mail senden' }).click();
    await kim.getByText('Der Mailserver ist nicht erreichbar.').waitFor({ timeout: 15000 });
    await bild(kim, 'mailserver-test');
    await kim.setViewportSize({ width: 360, height: 800 });
    assert.ok((await kim.evaluate(() => document.documentElement.scrollWidth)) <= 360, 'Verwaltung ist auf dem Smartphone zu breit');
    await bild(kim, 'mobil-mailserver');
    await kim.setViewportSize({ width: 1280, height: 900 });
    await kim.getByRole('button', { name: 'Mailserver: Ändern' }).click();
    await kim.getByLabel('Mailserver', { exact: true }).fill('');
    await kim.getByLabel('Dein Passwort').fill(passwort);
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByText('Der Versand von E-Mails ist ausgeschaltet.').waitFor();
    await kim.getByRole('link', { name: 'Haushalt und Personen' }).click();
    await kim.getByRole('button', { name: 'Person einladen' }).click();
    await bild(kim, 'einladen');
    await kim.getByLabel('E-Mail-Adresse', { exact: true }).fill('noa@example.test');
    await kim.getByRole('button', { name: 'Einladen', exact: true }).click();
    const zweiterLink = await kim.getByLabel('Einladungslink').inputValue();
    await bild(kim, 'haushalt');

    // Paperless-ngx ist freiwillig. Eine falsche Adresse wird erklärt, eine unerreichbare stört nicht.
    await kim.getByRole('link', { name: 'Paperless-Anbindung' }).click();
    await kim.getByRole('button', { name: 'Adresse: Ändern' }).click();
    await kim.getByLabel('Adresse von Paperless-ngx').fill('localhost:8000');
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByText('Bitte eine Adresse wie').waitFor();
    await kim.getByLabel('Adresse von Paperless-ngx').fill('http://paperless.invalid/dashboard');
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByText('Jetzt verbindet jede Person ihren eigenen Zugang.').waitFor();
    await bild(kim, 'paperless-anbindung');
    await kim.getByRole('link', { name: 'Zugang verbinden' }).click();
    await kim.getByRole('button', { name: 'Dein Zugang: Verbinden' }).click();
    await kim.getByLabel('Dein Schlüssel').fill('abc');
    await kim.getByRole('button', { name: 'Verbinden' }).click();
    await kim.getByText('Paperless-ngx ist nicht erreichbar.').waitFor();
    await bild(kim, 'paperless-einstellungen');

    const noa = await neu({ viewport: { width: 390, height: 844 } });
    await noa.goto(zweiterLink);
    await noa.getByLabel('Dein Name').fill('Noa');
    await noa.getByLabel('Passwort', { exact: true }).fill(passwort);
    await noa.getByLabel('Passwort wiederholen').fill(passwort);
    await noa.getByRole('button', { name: 'Zugang einrichten' }).click();
    await noa.getByRole('heading', { name: 'Hallo Noa' }).waitFor();
    await noa.getByRole('link', { name: 'Einstellungen' }).click();
    await noa.getByRole('button', { name: 'Hell', exact: true }).click();
    await noa.waitForFunction(() => document.documentElement.dataset.darstellung === 'hell');
    const breite = await noa.evaluate(() => document.documentElement.scrollWidth);
    assert.ok(breite <= 390, `Seite ist auf dem Smartphone ${breite} px breit`);
    await bild(noa, 'mobil');
    assert.deepEqual(await noa.locator('.seitenkopf a').allInnerTexts(), ['Mein Konto', 'Benachrichtigungen', 'Paperless'], 'Mitglieder sehen nur ihre eigenen Einstellungen');
    await noa.getByRole('link', { name: 'Benachrichtigungen' }).click();
    await noa.getByRole('heading', { name: 'Deine Erinnerungen' }).waitFor();
    await noa.getByRole('link', { name: 'Paperless', exact: true }).click();
    await noa.getByRole('heading', { name: 'Dein Zugang' }).waitFor();

    // Vertrag eintragen: Vorgaben, Berechnung, Bestätigung
    await kim.getByRole('link', { name: 'Verträge', exact: true }).click();
    await kim.getByRole('link', { name: 'Neuer Vertrag' }).click();
    // Schritt für Schritt: weiter geht es erst mit Vertragsart und Name, ein Tippfehler fällt gleich auf
    const weiter = (wer) => wer.getByRole('button', { name: 'Weiter', exact: true }).click();
    const schritt = (wer, name) => wer.locator('.schrittbalken [aria-current=step]', { hasText: name }).waitFor({ state: 'attached' });
    await weiter(kim);
    await schritt(kim, 'Vertragsart');
    assert.ok(await kim.getByRole('button', { name: 'Prüfen', exact: true }).isDisabled());
    await kim.getByLabel('Versicherung', { exact: true }).check();
    await weiter(kim);
    await kim.getByLabel('Name', { exact: true }).fill('Privathaftpflicht');
    await kim.getByLabel('Anbieter').fill('Musterversicherung');
    await kim.getByLabel('Objekt', { exact: true }).fill('Wohnung');
    await kim.getByLabel('Betrag in Euro').fill('abc');
    await kim.getByLabel('Zahlung').selectOption('jährlich');
    await bild(kim, 'vertrag-neu');
    await sichtbar(kim.getByRole('button', { name: 'Weiter', exact: true }), 'Weiter');
    await sichtbar(kim.locator('.schrittbalken [aria-current=step]'), 'Der Schrittbalken');
    await sichtbar(kim.getByRole('link', { name: 'Übersicht' }), 'Das Menü');
    await weiter(kim);
    await kim.getByText('Bitte einen Betrag wie 12,99 angeben.').waitFor();
    await kim.getByLabel('Betrag in Euro').fill('68,50');
    await weiter(kim);
    await kim.getByText('Mit üblichen Werten vorbelegt.').waitFor();
    assert.equal(await kim.getByLabel('Kündigungsfrist', { exact: true }).inputValue(), '3');
    await kim.getByLabel('Vertragsbeginn').fill('2019-04-01');
    await bild(kim, 'vertrag-neu-laufzeit');
    // „Zurück“ im Browser führt zum vorigen Schritt und behält alles
    await kim.goBack();
    await schritt(kim, 'Vertrag');
    assert.equal(await kim.getByLabel('Betrag in Euro').inputValue(), '68,50');
    await kim.goForward();
    await schritt(kim, 'Laufzeit');
    assert.equal(await kim.getByLabel('Vertragsbeginn').inputValue(), '2019-04-01');
    await weiter(kim);
    await kim.getByLabel('Wer kümmert sich darum?').selectOption('Noa');
    await weiter(kim);
    await kim.getByRole('heading', { name: 'Stimmt alles?' }).waitFor();
    await kim.getByText('68,50, jährlich').waitFor();
    await kim.getByText('3 Monate').waitFor();
    await bild(kim, 'vertrag-neu-pruefen');
    await kim.getByRole('button', { name: 'Vertrag ändern' }).click();
    await schritt(kim, 'Vertrag');
    await kim.getByRole('button', { name: 'Prüfen', exact: true }).click();
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByRole('heading', { name: 'Kündigen bis 31.12.' }).waitFor();
    await kim.getByText('um 12 Monate. Das kostet 68,50 €.').waitFor();
    await bild(kim, 'vertrag');
    await kim.getByRole('button', { name: 'Privathaftpflicht: weitere Funktionen' }).click();
    await bild(kim, 'vertrag-mehr');
    await kim.getByRole('link', { name: 'Dokument hochladen' }).click();
    await kim.getByText('Verbinde zuerst deinen eigenen Zugang.').waitFor();
    await kim.getByRole('link', { name: 'Privathaftpflicht', exact: true }).click();
    await kim.getByRole('button', { name: 'Privathaftpflicht: weitere Funktionen' }).click();
    await kim.getByRole('button', { name: 'Angaben stimmen' }).click();
    await kim.getByText('Die Frist gilt jetzt als geprüft.').waitFor();

    // Ein privater Vertrag bleibt privat, auch vor dem Verwalter
    await noa.getByRole('link', { name: 'Verträge', exact: true }).click();
    await noa.getByText('Privathaftpflicht').waitFor();
    await noa.getByRole('link', { name: 'Neuer Vertrag' }).click();
    // Nach dem Neuladen beginnt es wieder vorn, und die Auswahl springt nicht von selbst weiter
    await noa.getByLabel('Energie', { exact: true }).check();
    await weiter(noa);
    await schritt(noa, 'Vertrag');
    await noa.reload();
    await noa.waitForURL('**/vertraege/neu?schritt=1');
    await noa.getByLabel('Abo', { exact: true }).check();
    await bild(noa, 'mobil-neu-art');
    await weiter(noa);
    await noa.getByLabel('Name', { exact: true }).fill('Geschenk');
    await bild(noa, 'mobil-neu');
    await sichtbar(noa.getByRole('button', { name: 'Weiter', exact: true }), 'Weiter');
    await weiter(noa);
    await schritt(noa, 'Laufzeit');
    await weiter(noa);
    await noa.getByLabel('Wer darf den Vertrag sehen?').selectOption('Nur ich');
    await weiter(noa);
    await noa.getByText('fehlt noch').first().waitFor();
    await bild(noa, 'mobil-neu-pruefen');
    assert.ok((await noa.evaluate(() => document.documentElement.scrollWidth)) <= 390, 'Die Prüfung ist auf dem Smartphone zu breit');
    await sichtbar(noa.getByRole('button', { name: 'Speichern' }), 'Speichern');
    await noa.getByRole('button', { name: 'Speichern' }).click();
    await noa.getByRole('heading', { name: 'Angaben fehlen' }).waitFor();
    // Meldung, Menü und nächster Schritt bleiben am Smartphone stehen
    await sichtbar(noa.locator('.meldung', { hasText: 'Der Vertrag ist gespeichert.' }), 'Die Meldung');
    await sichtbar(noa.getByRole('button', { name: 'Geschenk: weitere Funktionen' }), 'Die drei Punkte');
    await sichtbar(noa.getByRole('link', { name: 'Kosten' }), 'Das Menü');
    await sichtbar(noa.getByRole('link', { name: 'Geschenk bearbeiten' }), 'Bearbeiten');
    await noa.getByRole('button', { name: 'Meldung schließen' }).click();
    await noa.locator('.meldung').waitFor({ state: 'detached' });
    const privat = noa.url();
    await noa.getByRole('link', { name: 'Verträge', exact: true }).click();
    await noa.getByText('Geschenk').waitFor();
    await bild(noa, 'mobil-liste');
    const listenbreite = await noa.evaluate(() => document.documentElement.scrollWidth);
    assert.ok(listenbreite <= 390, `Vertragsliste ist auf dem Smartphone ${listenbreite} px breit`);
    // Am Smartphone stehen alle Filter in einem Fenster, das von unten kommt
    await sichtbar(noa.getByRole('link', { name: 'Neuer Vertrag' }), 'Neuer Vertrag');
    await noa.getByRole('button', { name: 'Filter', exact: true }).click();
    const fenster = noa.getByRole('dialog', { name: 'Filter' });
    await fenster.getByLabel('Vertragsart').selectOption('Abo');
    await bild(noa, 'mobil-filter');
    await fenster.getByRole('button', { name: '1 Vertrag anzeigen' }).click();
    await fenster.waitFor({ state: 'detached' });
    assert.equal(await noa.getByText('Privathaftpflicht').count(), 0);
    await noa.getByRole('button', { name: 'Filter entfernen: Abo' }).click();
    await noa.getByText('Privathaftpflicht').waitFor();
    await kim.getByRole('link', { name: 'Verträge', exact: true }).click();
    await kim.getByLabel('Suchen').fill('muster noa');
    await kim.getByText('Privathaftpflicht').waitFor();
    assert.equal(await kim.getByText('Geschenk').count(), 0, 'Private Verträge sind für andere unsichtbar');

    // Filter: auswählen, beim Zurückkommen behalten, einzeln und ganz entfernen
    await kim.getByRole('button', { name: 'Filter', exact: true }).click();
    await kim.getByLabel('Zuständig', { exact: true }).selectOption('Noa');
    await kim.getByText('1 von 1 Vertrag', { exact: true }).waitFor();
    await kim.getByLabel('Objekt', { exact: true }).selectOption('Wohnung');
    await kim.getByRole('button', { name: 'Filter entfernen: Objekt: Wohnung' }).waitFor();
    await bild(kim, 'filter-objekt');
    await kim.getByLabel('Objekt', { exact: true }).selectOption('Ohne Objekt');
    await kim.getByText('0 von 1 Vertrag', { exact: true }).waitFor();
    await kim.getByLabel('Objekt', { exact: true }).selectOption('Alle Objekte');
    await kim.getByLabel('Frist ungeprüft').check();
    await kim.getByText('Kein Vertrag passt zu dieser Auswahl.').waitFor();
    await bild(kim, 'filter');
    await kim.getByRole('button', { name: 'Filter entfernen: Frist ungeprüft' }).click();
    await kim.getByRole('link', { name: 'Privathaftpflicht', exact: true }).click();
    await kim.getByRole('link', { name: 'Alle Verträge' }).click();
    await kim.getByRole('button', { name: 'Filter entfernen: Zuständig: Noa' }).waitFor();
    assert.equal(await kim.getByLabel('Suchen').inputValue(), 'muster noa');
    await kim.getByRole('button', { name: 'Zurücksetzen' }).click();
    await kim.getByLabel('Status').selectOption('Beendet');
    await kim.getByText('0 von 1 Vertrag', { exact: true }).waitFor();
    await kim.getByRole('button', { name: 'Zurücksetzen' }).click();
    await kim.goto(privat);
    await kim.getByRole('heading', { name: 'Nicht gefunden' }).waitFor();

    // Papierkorb und zurück
    await kim.goto(`${basis}/vertraege`);
    await kim.getByRole('button', { name: 'Privathaftpflicht löschen' }).click();
    await kim.getByRole('button', { name: 'In den Papierkorb' }).click();
    await kim.getByRole('button', { name: 'Weitere Funktionen', exact: true }).click();
    await kim.getByRole('link', { name: 'Papierkorb (1)' }).click();
    await kim.getByRole('button', { name: 'Privathaftpflicht: weitere Funktionen' }).click();
    await kim.getByRole('button', { name: 'Wiederherstellen' }).click();
    await kim.getByText('Der Vertrag ist wieder da.').waitFor();

    // Icon beim Bearbeiten anlegen, am Smartphone noch einmal verwenden, dann ändern und löschen
    const logo = (farbe) => ({ name: 'Musterlogo.svg', mimeType: 'image/svg+xml', buffer: Buffer.from(`<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 60 40"><rect width="60" height="40" fill="${farbe}"/></svg>`) });
    const geladen = async (ort, was) => {
        await ort.waitFor();
        assert.ok(await ort.evaluate((b) => b.decode().then(() => b.naturalWidth === 128)), `${was} wird nicht angezeigt`);
    };
    await kim.getByRole('link', { name: 'Privathaftpflicht bearbeiten' }).click();
    await kim.getByLabel('Anbieter').fill('Musterversicherung AG');
    await kim.getByRole('button', { name: 'Icon ändern' }).click();
    await kim.getByRole('button', { name: 'Neues Icon' }).click();
    await kim.getByLabel('Bild', { exact: true }).setInputFiles({ name: 'kaputt.png', mimeType: 'image/png', buffer: Buffer.from('kein Bild') });
    await kim.getByText('Dieses Bild lässt sich nicht verwenden.').waitFor();
    await kim.getByLabel('Bild', { exact: true }).setInputFiles(logo('#3355aa'));
    await geladen(kim.getByRole('img', { name: 'Vorschau' }), 'Die Vorschau');
    const iconfenster = kim.getByRole('dialog');
    assert.equal(await iconfenster.getByLabel('Name').inputValue(), 'Musterlogo');
    await bild(kim, 'icon-neu');
    await iconfenster.getByRole('button', { name: 'Speichern' }).click();
    await iconfenster.waitFor({ state: 'detached' });
    await kim.locator('.iconwahl').getByText('Musterlogo').waitFor();
    assert.equal(await kim.getByLabel('Anbieter').inputValue(), 'Musterversicherung AG', 'Eingaben bleiben beim Anlegen eines Icons erhalten');
    await bild(kim, 'icon-formular');
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await geladen(kim.locator('.seitenkopf img.icon'), 'Das Icon am Vertrag');
    await bild(kim, 'icon-vertrag');
    await noa.goto(`${privat}/bearbeiten`);
    await noa.getByRole('button', { name: 'Icon ändern' }).click();
    await bild(noa, 'mobil-iconwahl');
    await noa.getByRole('button', { name: 'Musterlogo' }).click();
    await noa.getByRole('button', { name: 'Speichern' }).click();
    await noa.locator('.seitenkopf img.icon').waitFor();
    await noa.getByRole('link', { name: 'Verträge', exact: true }).click();
    await noa.locator('.vertrag img.icon').nth(1).waitFor();
    await bild(noa, 'mobil-icons-liste');
    await noa.getByRole('button', { name: 'Weitere Funktionen', exact: true }).click();
    await noa.getByRole('link', { name: 'Icons verwalten' }).click();
    await noa.getByText('Geschenk, Privathaftpflicht').waitFor();
    await bild(noa, 'mobil-icons');
    assert.ok((await noa.evaluate(() => document.documentElement.scrollWidth)) <= 390, 'Icons sind auf dem Smartphone zu breit');
    await kim.goto(`${basis}/vertraege/icons`);
    await kim.getByText('Privathaftpflicht', { exact: true }).waitFor();
    await kim.getByRole('button', { name: 'Musterlogo bearbeiten' }).click();
    await kim.getByLabel('Bild', { exact: true }).setInputFiles(logo('#aa3355'));
    await kim.getByLabel('Name', { exact: true }).fill('Musterversicherung');
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByRole('dialog').waitFor({ state: 'detached' });
    await geladen(kim.locator('.person img.icon'), 'Das neue Icon');
    await bild(kim, 'icons');
    await kim.getByRole('button', { name: 'Musterversicherung löschen' }).click();
    await kim.getByRole('button', { name: 'Löschen', exact: true }).click();
    await kim.getByText('Noch keine Icons.').waitFor();
    await kim.getByRole('link', { name: 'Alle Verträge' }).click();
    await kim.getByRole('link', { name: 'Privathaftpflicht', exact: true }).click();

    // Kündigung von der Entscheidung bis zur Bestätigung. Das Laufzeitende liegt immer 60 Tage nach heute.
    const tag = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10);
    await kim.getByRole('link', { name: 'Privathaftpflicht bearbeiten' }).click();
    await kim.getByLabel('Laufzeit endet am, falls bekannt').fill(tag(60));
    await kim.getByLabel('Kündigungsfrist', { exact: true }).fill('1');
    await kim.getByLabel('Objekt', { exact: true }).selectOption('Neues Objekt …');
    await kim.getByLabel('Name des Objekts').fill('Haus');
    await bild(kim, 'objekt');
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByText(/^Geändert: Objekt.*Laufzeitende, Kündigungsfrist/).waitFor();
    await kim.getByRole('link', { name: 'Übersicht' }).click();
    await kim.getByRole('button', { name: 'Privathaftpflicht: weitere Funktionen' }).waitFor();
    await bild(kim, 'uebersicht-voll');
    await noa.goto(`${basis}/`);
    await noa.getByRole('button', { name: 'Privathaftpflicht: weitere Funktionen' }).click();
    await noa.getByRole('button', { name: 'Behalten', exact: true }).waitFor();
    await bild(noa, 'mobil-mehr');
    await noa.keyboard.press('Escape');
    await bild(noa, 'mobil-uebersicht');
    assert.ok((await noa.evaluate(() => document.documentElement.scrollWidth)) <= 390, 'Übersicht ist auf dem Smartphone zu breit');
    await kim.getByRole('button', { name: 'Privathaftpflicht: weitere Funktionen' }).click();
    await kim.getByRole('button', { name: 'Kündigen', exact: true }).click();
    await kim.getByRole('heading', { name: 'Kündigungen' }).waitFor();
    await kim.getByRole('link', { name: 'Privathaftpflicht', exact: true }).click();
    await kim.getByRole('heading', { name: 'Kündigung verschicken' }).waitFor();
    await kim.getByRole('button', { name: 'Privathaftpflicht: weitere Funktionen' }).click();
    await kim.getByRole('button', { name: 'Ist verschickt' }).click();
    assert.equal(await kim.getByLabel('Gekündigt zum').inputValue(), tag(60));
    await bild(kim, 'verschickt');
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByRole('heading', { name: 'Bestätigung steht aus' }).waitFor();
    await kim.getByRole('button', { name: 'Privathaftpflicht: weitere Funktionen' }).click();
    await kim.getByRole('button', { name: 'Bestätigung ist da' }).click();
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByRole('heading', { name: 'Endet am' }).waitFor();
    await bild(kim, 'gekuendigt');
    await kim.getByRole('link', { name: 'Termine' }).click();
    await kim.getByRole('heading', { name: 'Termine' }).waitFor();
    await kim.getByRole('link', { name: 'Privathaftpflicht', exact: true }).waitFor();
    await bild(kim, 'termine');
    await kim.getByRole('link', { name: 'Kosten' }).click();
    await kim.getByRole('heading', { name: 'Nach Vertragsart' }).waitFor();
    await kim.getByText('68,50 € im Jahr').waitFor();
    await bild(kim, 'kosten');
    await noa.goto(`${basis}/kosten`);
    await noa.getByText('68,50 € im Jahr').waitFor();
    await bild(noa, 'mobil-kosten');
    assert.ok((await noa.evaluate(() => document.documentElement.scrollWidth)) <= 390, 'Kosten sind auf dem Smartphone zu breit');
    await kim.getByRole('link', { name: 'Verträge', exact: true }).click();
    await kim.getByRole('button', { name: 'Weitere Funktionen', exact: true }).click();
    const [tabelle] = await Promise.all([kim.waitForEvent('download'), kim.getByRole('link', { name: 'Als Tabelle herunterladen' }).click()]);
    assert.match(tabelle.suggestedFilename(), /^vertraege-.*\.csv$/);

    // Sicherungen: Der Dienst führt aus, was die Anwendung beauftragt
    await kim.goto(`${basis}/einstellungen/erweitert`);
    for (const anzahl of [1, 2]) {
        await kim.getByRole('button', { name: 'Jetzt sichern' }).click();
        await kim.getByRole('button', { name: 'Wird gesichert' }).waitFor();
        await kim.getByRole('button', { name: 'Jetzt sichern' }).waitFor({ timeout: 60000 });
        assert.equal(await kim.locator('.sicherung', { hasText: 'Von Hand' }).count(), anzahl);
    }
    const gesichert = await kim.locator('.sicherung').count();
    assert.equal(await kim.locator('.sicherung').first().getByRole('button', { name: 'löschen' }).count(), 0, 'Die neueste Sicherung ist nicht löschbar');
    await kim.locator('.sicherung').first().getByRole('button', { name: 'weitere Funktionen' }).click();
    await kim.getByText('./deploy.sh restore ./backups/').waitFor();
    await kim.keyboard.press('Escape');
    await kim.locator('.sicherung').nth(1).getByRole('button', { name: 'löschen' }).click();
    await kim.getByLabel('Dein Passwort').fill('falsch');
    await kim.getByRole('button', { name: 'Endgültig löschen' }).click();
    await kim.getByText('Das Passwort stimmt nicht.').waitFor();
    await kim.getByLabel('Dein Passwort').fill(passwort);
    await bild(kim, 'erweitert');
    await kim.getByRole('button', { name: 'Endgültig löschen' }).click();
    await kim.waitForFunction((n) => document.querySelectorAll('.sicherung').length === n, gesichert - 1, { timeout: 60000 });
    await kim.getByRole('button', { name: 'Tägliche Sicherung: Ändern' }).click();
    await kim.getByLabel('Tägliche Sicherungen', { exact: true }).selectOption('Die letzten 14 behalten');
    await kim.getByLabel('Dein Passwort').fill(passwort);
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByText('Die Einstellung ist gespeichert.').waitFor();

    // Protokoll, ohne Verträge und nur für Verwalter
    await kim.getByLabel('Protokoll filtern').selectOption('Personen');
    await kim.getByText('Noa ist dem Haushalt beigetreten.').waitFor();
    await kim.waitForFunction(() => !document.querySelector('main').innerText.includes('hat sich angemeldet'));
    await kim.getByLabel('Protokoll filtern').selectOption('Alles');
    await kim.getByText('Noa hat sich angemeldet.').waitFor();
    assert.ok(!/Geschenk|Privathaftpflicht/.test(await kim.locator('main').innerText()), 'Verträge gehören nicht ins Protokoll');
    await bild(kim, 'protokoll');
    await kim.setViewportSize({ width: 360, height: 800 });
    assert.ok((await kim.evaluate(() => document.documentElement.scrollWidth)) <= 360, 'Erweitert ist auf dem Smartphone zu breit');
    await bild(kim, 'mobil-erweitert');
    await kim.setViewportSize({ width: 1280, height: 900 });
    await kim.goto(`${basis}/einstellungen/haushalt`);

    // Letzter Verwalter bleibt, entfernte Personen verlieren den Zugang sofort
    await kim.reload();
    const person = (name) => kim.locator('.person', { hasText: name });
    assert.equal(await person('Kim').getByRole('button').count(), 0, 'Der letzte Verwalter ist nicht entfernbar');
    await person('Noa').getByRole('button', { name: 'Rolle von Noa ändern' }).click();
    await kim.getByLabel('Rolle', { exact: true }).selectOption('Verwalter');
    await kim.getByRole('button', { name: 'Speichern' }).click();
    await kim.getByText('Die Rolle ist geändert.').waitFor();
    await bild(kim, 'personen');
    await person('Noa').getByRole('button', { name: 'Noa entfernen' }).click();
    await kim.getByRole('button', { name: 'Zugang entfernen' }).click();
    await person('Noa').waitFor({ state: 'detached' });
    await noa.goto(`${basis}/`);
    await noa.getByText('Dein Zugang zu diesem Haushalt wurde entfernt.').waitFor();

    // Zweiter Faktor: einrichten, mit Ersatzcode und mit App-Code anmelden
    await kim.goto(`${basis}/einstellungen`);
    await kim.getByRole('button', { name: 'Zweiter Faktor: Einrichten' }).click();
    await kim.getByLabel('Dein Passwort').fill(passwort);
    await kim.getByRole('button', { name: 'Weiter' }).click();
    await kim.getByRole('img', { name: 'QR-Code zum Einrichten' }).waitFor();
    assert.ok(await kim.locator('.qr').evaluate((b) => b.decode().then(() => b.naturalWidth > 0)), 'QR-Code wird nicht angezeigt');
    await bild(kim, 'faktor-einrichten');
    const schluessel = await kim.locator('code').innerText();
    await kim.getByLabel('Code aus der App').fill(totp(schluessel));
    await kim.getByRole('button', { name: 'Einschalten' }).click();
    await kim.getByRole('heading', { name: 'Deine Ersatzcodes' }).waitFor();
    const ersatz = await kim.locator('.codes li').allInnerTexts();
    assert.equal(ersatz.length, 8);
    await kim.setViewportSize({ width: 360, height: 800 });
    assert.ok((await kim.evaluate(() => document.documentElement.scrollWidth)) <= 360, 'Ersatzcodes sind auf dem Smartphone zu breit');
    await kim.setViewportSize({ width: 1280, height: 900 });
    await bild(kim, 'faktor-ersatzcodes');
    const [datei] = await Promise.all([kim.waitForEvent('download'), kim.getByRole('link', { name: 'Als Datei speichern' }).click()]);
    assert.equal(datei.suggestedFilename(), 'ersatzcodes.txt');
    await kim.getByRole('link', { name: 'Ich habe sie gesichert' }).click();
    await kim.getByText('Noch 8 Ersatzcodes').waitFor();
    await bild(kim, 'faktor-konto');
    const abmelden = async () => {
        await kim.getByRole('button', { name: 'Abmelden' }).click();
        await kim.getByRole('heading', { name: 'Anmelden' }).waitFor();
        await kim.getByLabel('E-Mail-Adresse').fill('kim@example.test');
        await kim.getByLabel('Passwort', { exact: true }).fill(passwort);
        await kim.getByRole('button', { name: 'Anmelden' }).click();
        await kim.getByRole('heading', { name: 'Code eingeben' }).waitFor();
    };
    await abmelden();
    await kim.getByLabel('Code', { exact: true }).fill('000000');
    await kim.getByRole('button', { name: 'Anmelden' }).click();
    await kim.getByText('Der Code stimmt nicht oder wurde schon benutzt.').waitFor();
    await bild(kim, 'faktor-anmelden');
    await kim.getByRole('button', { name: 'Ersatzcode verwenden' }).click();
    await kim.getByLabel('Ersatzcode', { exact: true }).fill(ersatz[0]);
    await kim.getByRole('button', { name: 'Anmelden' }).click();
    await kim.getByRole('heading', { name: 'Hallo Kim M.' }).waitFor();
    await abmelden();
    await kim.getByLabel('Code', { exact: true }).fill(totp(schluessel, 1));
    await kim.getByRole('button', { name: 'Anmelden' }).click();
    await kim.getByRole('heading', { name: 'Hallo Kim M.' }).waitFor();
    await kim.goto(`${basis}/einstellungen`);
    await kim.getByText('Noch 7 Ersatzcodes').waitFor();
    await kim.getByRole('button', { name: 'Zweiter Faktor: Ändern' }).click();
    await kim.getByLabel('Dein Passwort').fill(passwort);
    await kim.getByRole('button', { name: 'Ausschalten' }).click();
    await kim.getByText('Der zweite Faktor ist ausgeschaltet.').waitFor();

    // Ein zweites Gerät abmelden, auch wenn es angemeldet bleiben sollte
    const handy = await neu({ viewport: { width: 360, height: 800 }, userAgent: 'Mozilla/5.0 (Linux; Android 15) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Mobile Safari/537.36' });
    await handy.goto(`${basis}/anmelden`);
    await handy.getByLabel('E-Mail-Adresse').fill('kim@example.test');
    await handy.getByLabel('Passwort', { exact: true }).fill(passwort);
    await handy.getByLabel('Auf diesem Gerät angemeldet bleiben').check();
    await handy.getByRole('button', { name: 'Anmelden' }).click();
    await handy.getByRole('heading', { name: 'Hallo Kim M.' }).waitFor();
    await handy.goto(`${basis}/einstellungen`);
    await handy.getByRole('button', { name: 'Alle anderen abmelden' }).waitFor();
    await bild(handy, 'mobil-geraete');
    assert.ok((await handy.evaluate(() => document.documentElement.scrollWidth)) <= 360, 'Mein Konto ist auf dem Smartphone zu breit');
    await kim.reload();
    await kim.getByText('bleibt angemeldet').waitFor();
    await bild(kim, 'geraete');
    await kim.getByRole('button', { name: 'Chrome auf Android abmelden' }).click();
    await bild(kim, 'geraet-abmelden');
    await kim.getByRole('button', { name: 'Abmelden', exact: true }).last().click();
    await kim.getByText('Das Gerät ist abgemeldet.').waitFor();
    assert.equal(await kim.locator('.geraet').count(), 1);
    await handy.goto(`${basis}/`);
    await handy.getByText('Dieses Gerät wurde abgemeldet.').waitFor();

    // Eigene Adresse ändern. Ohne Mailserver gilt sie sofort.
    await kim.getByRole('button', { name: 'E-Mail-Adresse: Ändern' }).click();
    await kim.getByLabel('Neue E-Mail-Adresse').fill('kim.neu@example.test');
    await kim.getByLabel('Dein Passwort').fill(passwort);
    await bild(kim, 'email-aendern');
    await kim.getByRole('button', { name: 'Adresse ändern' }).click();
    await kim.getByText('Deine neue Adresse ist gespeichert.').waitFor();
    await kim.goto(`${basis}/email-bestaetigen/falsch`);
    await kim.getByRole('heading', { name: 'Link ungültig' }).waitFor();
    await kim.goto(`${basis}/einstellungen`);

    await kim.getByRole('button', { name: 'Abmelden' }).click();
    await kim.getByRole('heading', { name: 'Anmelden' }).waitFor();
    await kim.getByLabel('E-Mail-Adresse').fill('KIM.neu@example.test');
    await kim.getByLabel('Passwort', { exact: true }).fill(passwort);
    await bild(kim, 'anmelden');
    await kim.getByRole('button', { name: 'Anmelden' }).click();
    await kim.getByRole('heading', { name: 'Hallo Kim M.' }).waitFor();

    // Englisch gilt für das eigene Konto, ohne Anmeldung zählt die Sprache des Browsers
    await kim.getByRole('link', { name: 'Einstellungen' }).click();
    await kim.getByRole('button', { name: 'English' }).click();
    await kim.getByRole('link', { name: 'Overview' }).waitFor();
    assert.equal(await kim.evaluate(() => document.documentElement.lang), 'en');
    await bild(kim, 'englisch-konto');
    await kim.getByRole('link', { name: 'Contracts', exact: true }).click();
    await kim.getByRole('link', { name: 'Privathaftpflicht', exact: true }).click();
    await kim.getByText('€68.50 per year').waitFor();
    await kim.getByText(/^Cancellation sent on \d+ \w{3} \d{4}/).waitFor();
    await bild(kim, 'englisch-vertrag');
    for (const seite of ['', 'vertraege', 'termine', 'kosten', 'einstellungen', 'einstellungen/haushalt', 'einstellungen/erweitert']) {
        await kim.setViewportSize({ width: 360, height: 800 });
        await kim.goto(`${basis}/${seite}`);
        assert.ok((await kim.evaluate(() => document.documentElement.scrollWidth)) <= 360, `Auf Englisch ist /${seite} auf dem Smartphone zu breit`);
    }
    await kim.setViewportSize({ width: 1280, height: 900 });
    await kim.goto(`${basis}/einstellungen`);
    await kim.getByRole('button', { name: 'Deutsch' }).click();
    await kim.getByRole('link', { name: 'Übersicht' }).waitFor();
    const gast = await neu({ locale: 'en-GB' });
    await gast.goto(`${basis}/anmelden`);
    await gast.getByRole('button', { name: 'Sign in' }).waitFor();

    await kim.goto(`${basis}/gibt-es-nicht`);
    await kim.getByRole('heading', { name: 'Nicht gefunden' }).waitFor();

    assert.deepEqual(fehler, [], 'Fehler in der Browserkonsole');
    await browser.close();
    console.log('Browser-Test bestanden');
})().catch((e) => {
    console.error(e);
    process.exit(1);
});
