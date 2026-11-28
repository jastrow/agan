---
id: E1-F10
titel: Aufräumen – abgelaufene Bestellungen und Warenkörbe löschen (Cronjob), Admin-Freigabe, Löschkonzept
epic: E1
status: Offen
voraussetzungen:
  - E1-F8
  - E1-F9
  - E1-F4
---

# E1-F10: Aufräumen – abgelaufene Bestellungen und Warenkörbe löschen (Cronjob), Admin-Freigabe, Löschkonzept

## User Story
Als Betreiber will ich, dass abgelaufene Bestellungen und Warenkörbe automatisch gelöscht werden und Admins Sperren aufheben können. Nutzen: keine Datenreste, keine dauerhaft blockierten Waren, klares Löschkonzept.

## Aufgaben
> Entwurf. Endgültig erst nach Beantwortung der offenen Fragen.

### 1. Umfang
- [ ] Nur Backend (Symfony), kein Frontend
- [ ] Console-Command(s) für Aufräumen, Aufruf per externem Cron; kein Scheduler (nicht im Tech-Stack)
- [ ] Keine Rollen

### 2. Abgelaufene Bestellungen löschen
- [ ] Bestellungen im Status `in_bestellung` mit abgelaufener Sperre (60 min, E1-F9) löschen
- [ ] Abgebrochene Bestellungen löschen (Frist: Offene Fragen)
- [ ] Positionen der Bestellung mitlöschen
- [ ] Sperren der gelöschten Bestellung sind frei (`lockedUntil`/`lockedBy` leer)
- [ ] Abgeschlossene Bestellungen (`bestellt`) und `Ware.bestellung` nicht verwaisen lassen: siehe Löschkonzept

### 3. Warenkörbe löschen
- [ ] Löschregel für Warenkörbe (E1-F8 kennt keinen Ablauf): Offene Fragen
- [ ] Gilt für DB-Warenkörbe; Session-Warenkörbe laufen mit der Session ab

### 4. Admin „freigeben“ (aus E1-F9 verschoben)
- [ ] `POST /api/v1/admin/waren/{id}/freigeben` (Admin-Firewall E1-F4): hebt Sperre auf
- [ ] Wirkung und Fehlerfälle: Offene Fragen
- [ ] Ohne Admin-JWT → 401 Problem Details
- [ ] OpenAPI-Doku, Funktionstests

### 5. Löschkonzept (DSGVO, aus E1-F9 verschoben)
- [ ] Aufbewahrung abgeschlossener Bestellungen (Demo: keine Personendaten an `Bestellung`)
- [ ] Löschregeln für Customer-bezogene Daten (Warenkorb, Bestellungen)
- [ ] Konzept dokumentieren (Offene Fragen)

## Akzeptanzkriterien
> Entwurf. Nach Klärung der offenen Fragen finalisieren.
- Command löscht abgelaufene `in_bestellung`-Bestellungen samt Positionen (MockClock)
- Laufende Bestellungen (Sperre in der Zukunft) bleiben
- Abgeschlossene Bestellungen und verkaufte Waren bleiben konsistent (`Ware.bestellung` zeigt auf existierende Bestellung)
- Admin „freigeben“: Sperre aufgehoben; ohne Admin-JWT → 401
- Command idempotent, mehrfacher Lauf ohne Fehler
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- Bestellung läuft nach 1 Stunde ab und wird gelöscht; Cronjob später → User 2026-11-28
- Cronjob löscht auch Warenkörbe und Bestellungen → User 2026-11-28
- Admin „freigeben“ gehört in diese Story → User 2026-11-28
- Löschkonzept (DSGVO) gehört in diese Story → User 2026-11-28

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

- **Warenkorb-Löschregel:** E1-F8 hat „kein Ablauf“. Wann werden Warenkörbe gelöscht? (Empfehlung: DB-Warenkorb ohne Aktivität seit 90 Tagen leeren; Warenkorb-Zeile bleibt. Optionen: Empfehlung / andere Frist / Position-Alter (`hinzugefuegtAm`) statt Aktivität)
- **Abgebrochene Bestellungen:** Sofort oder nach Frist löschen? (Empfehlung: im selben Lauf wie abgelaufene. Optionen: Empfehlung / nach Frist)
- **Abgeschlossene Bestellungen:** Aufbewahren oder löschen? (Empfehlung: aufbewahren; kein Auto-Löschen (rechtlich klären), da `Ware.bestellung` darauf zeigt. Optionen: Empfehlung / Löschen mit Ware-Verweis entfernen)
- **Admin „freigeben“:** Wirkung und Fehlerfälle? (Empfehlung: hebt Sperre aller Waren der betroffenen Bestellung auf, Bestellung `abgebrochen`; Ware nicht gesperrt → 409; Ware unbekannt/gelöscht → 404. Optionen: ganze Bestellung / nur diese Ware)
- **Cron-Aufruf:** Command-Name und Takt? (Empfehlung: `app:aufraeumen`, alle 15 min per externem Cron. Optionen: Empfehlung / getrennte Commands je Objekt)
