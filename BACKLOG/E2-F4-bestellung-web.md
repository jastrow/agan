---
id: E2-F4
titel: Bestellung im Web (Gast, Demo): Waren aus Warenkorb sperren und bestellen
epic: E2
status: mergerequest
voraussetzungen:
  - E1-F9
  - E2-F3
---

# E2-F4: Bestellung im Web (Gast, Demo): Waren aus Warenkorb sperren und bestellen

## User Story
Als Gast will ich die Waren aus meinem Warenkorb im Web bestellen. Nutzen: Kauf abschließen (Demo), ohne dass dieselbe Einzelware zeitgleich an andere verkauft wird.

## Aufgaben

### 1. Umfang / Abgrenzung
- [ ] Nur Web-Seiten und Web-Controller; Domänenlogik existiert (E1-F9): `BestellungStarten`, `BestellungAbschliessen`, `BestellungAbbrechen`, `SessionBestellung`, `GastBestellungSitzung`, `BestellDrosselung`
- [ ] Keine neue Domänenlogik, keine neue Entity, keine Migration, kein neues Paket
- [ ] Nur Gast (Session, Firewall `main`); Customer-Web-Bestellung später mit Customer-Web-Login (`E2-F1-frontend-setup.md`, „Später“); Customer bestellt weiter per API
- [ ] Demo: keine Bestätigungsmail, keine Zahlung, keine Personen-/Adressdaten, keine Bestellhistorie, keine Bestellnummer
- [ ] Nicht Teil: Löschen abgelaufener Bestellungen, Admin „freigeben“ (E1-F10)
- [ ] Keine Rollen
- [ ] Wording: „Bestellung“ statt „Checkout“/„Kasse“ (E1-F9)

### 2. Warenkorb-Seite (`/warenkorb`, E2-F3)
- [ ] Button „Bestellen“ (POST mit CSRF), nur sichtbar bei mindestens einer Position
- [ ] Hinweis „Nur Demo“ (keine Zahlung, keine Mail) und Hinweis, dass Waren bei „Bestellen“ 60 min gesperrt werden
- [ ] Bei laufender eigener Bestellung: Link „Zur laufenden Bestellung“ statt Button „Bestellen“
- [ ] Bei laufender eigener Bestellung: Warenkorb gesperrt (siehe Abschnitt 4a)

### 3. Bestellung starten (Sperre)
- [ ] Route (Empfehlung): `POST /bestellung/starten` (`web_bestellung_starten`), CSRF Token-ID `bestellung` (stateless, wie E2-F3)
- [ ] Positionen aus `SessionWarenkorb`, Aufruf `BestellungStarten`, Bestell-ID über `SessionBestellung` in der Session
- [ ] Rate Limit: `BestellDrosselung` (5 / h, Gast je IP) im Web-Controller anwenden; zählt jeden Versuch
- [ ] Erfolg: 303 auf Bestellübersicht
- [ ] Laufende eigene Bestellung vorhanden: keine neue Bestellung, 303 auf Bestellübersicht
- [ ] Fehlerfälle (deutsche Meldung, Warenkorb unverändert, nichts gesperrt):
  - `warenkorb-leer`: „Der Warenkorb ist leer.“, Redirect `/warenkorb`
  - `waren-nicht-bestellbar`: Liste der Waren mit Grund (`unbekannt`, `geloescht`, `verkauft`, `gesperrt`), Redirect `/warenkorb`
  - `bestellung-konflikt`: Meldung „Parallel bestellt, bitte erneut versuchen“, Redirect `/warenkorb`
  - Warenkorb > 50: nicht möglich (E1-F8), keine eigene Behandlung
  - Rate Limit: Antwort 429 mit deutscher Meldung und Wartezeit

### 4. Bestellübersicht
- [ ] Route (Empfehlung): `GET /bestellung` (`web_bestellung`), Bestell-ID aus der Session (keine ID in der URL)
- [ ] Anzeige je Position: Kurzinfo Ware, Warenkorb-Preis, Bestellpreis, Hinweis bei Abweichung
- [ ] Anzeige Summe (aus Bestellpreisen), „Gesperrt bis“ (`lockedUntil`)
- [ ] Buttons „Verbindlich bestellen“ und „Abbrechen“ (je POST mit CSRF)
- [ ] Keine laufende Bestellung in der Session, abgebrochen oder abgelaufen: Flash + Redirect `/warenkorb`
- [ ] Seite setzt keine Session, wenn keine existiert (kein Cookie ohne Aktion, wie E2-F3)
- [ ] Hinweis: Warenkorb ist gesperrt, bis Bestellung abgeschlossen oder abgebrochen wird

### 4a. Warenkorb gesperrt bei laufender Bestellung
- [ ] „Laufend“ = eigene Bestellung in Session, nicht abgebrochen, nicht abgelaufen, nicht abgeschlossen
- [ ] Solange laufend: alle Warenkorb-Änderungen (Hinzufügen, Entfernen, Leeren, Tauschen) abgelehnt: Flash „Der Warenkorb ist gesperrt, solange eine Bestellung läuft.“, 303 auf Bestellübersicht
- [ ] Prüfung zentral im Web-Service für Warenkorb-Aktionen (E2-F3), nicht in jedem Controller
- [ ] `/warenkorb` und Shop: Änderungs-Buttons nicht angezeigt bzw. deaktiviert
- [ ] Nach Abbrechen oder Ablauf: Warenkorb wieder änderbar

### 5. Bestellung abschließen
- [ ] Route (Empfehlung): `POST /bestellung/abschliessen` (`web_bestellung_abschliessen`), CSRF, Rate Limit wie Start (5 / h, getrennter Zähler Abschluss)
- [ ] Aufruf `BestellungAbschliessen` über `SessionBestellung`; Erfolg entfernt Positionen aus `SessionWarenkorb` und Bestell-ID aus Session (Service)
- [ ] Erfolg: 303 auf Bestätigungsseite (Route Empfehlung: `GET /bestellung/bestaetigung`, `web_bestellung_bestaetigung`)
- [ ] Fehlerfälle (deutsche Meldung, kein 500):
  - `bestellung-abgelaufen`: „Die Bestellung ist abgelaufen. Bitte neu bestellen.“, Redirect `/warenkorb`
  - `bestellung-abgebrochen`, `bestellung-abgeschlossen`, `bestellung-nicht-gefunden`: Meldung, Redirect `/warenkorb`
  - Rate Limit: 429 mit Meldung

### 6. Bestellung abbrechen
- [ ] Route (Empfehlung): `POST /bestellung/abbrechen` (`web_bestellung_abbrechen`), CSRF
- [ ] Aufruf `BestellungAbbrechen`; Sperren frei, Bestell-ID aus Session entfernt
- [ ] Erfolg: 303 auf `/warenkorb`, Flash „Die Bestellung wurde abgebrochen.“; Warenkorb bleibt gefüllt
- [ ] Abbrechen bereits abgebrochener/abgelaufener Bestellung: idempotent, Meldung statt Fehler

### 7. Bestätigungsseite
- [ ] Meldung „Bestellung abgeschlossen“ (Demo, keine Mail, keine Zahlung), Link zum Shop
- [ ] Zusätzlich Summe und Positionen (Kurzinfo Ware, Bestellpreis) der abgeschlossenen Bestellung
- [ ] Daten einmalig per Flash aus dem Abschluss-Ergebnis (keine Bestell-ID in Session/URL)
- [ ] Ohne Flash-Daten (Reload, direkter Aufruf, ohne Abschluss): Redirect Shop

### 8. Gemeinsam
- [ ] Fachliche Exceptions aus `src/Bestellung/Exception` gezielt abfangen (sonst 500)
- [ ] Beträge „1.234,56 €“ (Twig-Filter `preis`), Texte deutsch, Bootstrap 5, kein jQuery
- [ ] Layout: Navbar-Badge wie E2-F3; Flash über `flash_meldungen`
- [ ] Web-Controller dünn, Logik in Services (ggf. kleiner Web-Service analog `WarenkorbAktionen`/`WarenkorbAntwort`)
- [ ] `/api` bleibt stateless, kein Session-Cookie

### 9. Tests (je Abschnitt Red/Green)
- [ ] Functional: Start ok (Waren gesperrt, `lockedUntil` = jetzt + 60 min per MockClock, Redirect auf Übersicht)
- [ ] Functional: Start mit leerem Warenkorb, verkaufter Ware, fremd gesperrter Ware → Meldung, nichts gesperrt
- [ ] Functional: Übersicht zeigt Positionen, beide Preise, Abweichungs-Hinweis, Summe, „Gesperrt bis“
- [ ] Functional: Abschließen ok (Waren verkauft, Warenkorb leer, Bestell-ID aus Session, keine Mail versendet)
- [ ] Functional: Abschließen nach 60 min → Meldung „abgelaufen“, nichts verkauft
- [ ] Functional: Abbrechen (Sperren frei, Warenkorb unverändert), Abbrechen idempotent
- [ ] Functional: ohne CSRF 403 (Start, Abschließen, Abbrechen)
- [ ] Functional: 6. Start innerhalb 1 h → 429; Abschluss-Limit getrennt
- [ ] Functional: andere Session greift nicht auf fremde Bestellung zu (kein Zugriff, Redirect)
- [ ] Functional: Start bei laufender Bestellung → keine neue Bestellung, Redirect Übersicht
- [ ] Functional: laufende Bestellung → Hinzufügen/Entfernen/Leeren/Tauschen abgelehnt, Warenkorb unverändert
- [ ] Functional: nach Abbrechen und nach Ablauf (MockClock) Warenkorb wieder änderbar
- [ ] Functional: Bestätigungsseite zeigt Summe und Positionen einmalig; Reload → Redirect Shop
- [ ] Functional: `GET /bestellung` ohne Session setzt kein Cookie
- [ ] Functional: `/warenkorb` zeigt „Bestellen“ nur mit Positionen
- [ ] Gesamt: bestehende Tests grün (inkl. `/api` ohne Session-Cookie)

## Akzeptanzkriterien
- Gast mit gefülltem Warenkorb kann „Bestellen“ auslösen; alle Waren sind danach 60 min gesperrt (`lockedUntil`, `lockedBy`), Bestellübersicht zeigt Positionen, Preise, Summe, Sperrzeit.
- Preisabweichung zwischen Warenkorb-Preis und aktuellem Preis wird angezeigt; Bestellpreis gilt.
- „Verbindlich bestellen“: Bestellung `bestellt`, Waren `verkauft`, Positionen aus Session-Warenkorb entfernt, Bestell-ID aus Session entfernt, Bestätigungsseite erreichbar.
- „Abbrechen“: Sperren frei, Bestellung `abgebrochen`, Warenkorb unverändert.
- Fehlerfälle (leer, Ware nicht bestellbar mit Grund, Konflikt, abgelaufen, abgebrochen/abgeschlossen, Rate Limit 429) zeigen deutsche Meldung, kein 500.
- Solange eine Bestellung läuft, ist der Warenkorb nicht änderbar; nach Abbrechen/Ablauf wieder änderbar.
- Bestätigungsseite zeigt einmalig Summe und Positionen.
- Alles oder nichts: bei einer nicht sperrbaren Ware ist keine Ware gesperrt.
- Alle POST nur mit gültigem CSRF-Token (sonst 403).
- Rate Limit 5 / h je IP für Start und Abschluss.
- Zugriff nur mit der eigenen Session; fremde Session erreicht die Bestellung nicht.
- Keine Mail, keine Zahlung, keine Personen-/Adressdaten, keine neue Entity/Migration, kein neues Paket.
- Öffentliche Seiten und `GET /bestellung` ohne Aktion setzen kein Session-Cookie; `/api` stateless.
- `composer test`, `composer stan`, `composer cs`, `lint:container`, `lint:twig`: grün.

## Entscheidungen
- Wording „Checkout“/„Auschecken“ → „Bestellung“ → E1-F9 (User 2026-11-28)
- Demo, kein echter Zahlungsverkehr, keine Bestätigungsmail → User 2026-11-30 (Auftrag), E1-F9
- Umfang nur Sperren/Abwickeln bisheriger Daten und Waren (Services E1-F9) → User 2026-11-30
- Nur Gast im Web, da kein Customer-Web-Login; Customer-Web-Bestellung später → PO-Empfehlung
- Bestell-ID nur in der Session, nicht in der URL (E1-F9) → folgt aus E1-F9
- Rate Limit 5 / h Start und Abschluss, Gast je IP, Anwendung im Web-Controller → E1-F9
- Sperre 60 min, alles oder nichts, max. 50 Waren, eine laufende Bestellung je Gast-Session → E1-F9
- Preis = aktueller Preis zum Bestellstart, Anzeige beider Preise → E1-F9
- Löschen abgelaufener Bestellungen, Admin „freigeben“ → E1-F10, nicht hier
- Bestätigungsseite: was zeigt sie? → B: Meldung + Summe und Positionen, einmalig per Flash-Daten (User 2026-11-30)
- Warenkorb ändern bei laufender Bestellung? → B: Änderungen gesperrt, solange Bestellung läuft; nach Abbrechen/Ablauf wieder änderbar (User 2026-11-30)
- Routen/Seitennamen: Empfehlung, Umsetzung darf anpassen, wenn Symfony-Standard besser passt → PO-Empfehlung

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: Web-Bestellung für Gast (E2-F4) auf Basis der Services aus E1-F9, Aufgaben/AK/Entscheidungen siehe Datei.

Vorab prüfen:
- Warenkorb-Sperre (Abschnitt 4a): Warenkorb-Aktionen aus E2-F3 (`WarenkorbAktionen`) zentral um Prüfung „Bestellung läuft“ erweitern, Controller dünn halten. Auch Shop-Seiten mit „In den Warenkorb“ betroffen.
- „Laufend“ über `SessionBestellung` + Status/`lockedUntil` per Clock bestimmen; keine neue Entity, keine Migration.
- Bestätigungsseite: Flash-Daten (Summe, Positionen) aus Abschluss-Ergebnis, keine Bestell-ID in Session/URL.
- GET-Seiten ohne Aktion dürfen keine Session/Cookie setzen (Session nur lesen, wenn Cookie existiert).

Vorgaben: Routen sind Empfehlungen, Symfony-Standard bevorzugen. Reihenfolge: 1 Start/Übersicht, 2 Abbrechen, 3 Abschließen/Bestätigung, 4 Warenkorb-Sperre.

Ablauf: Skill `feature-umsetzen`.
```

