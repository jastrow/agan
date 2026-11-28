---
id: E1-F5c
titel: Admin – Preisänderung und Löschen gesperrter Ware verbieten
epic: E1
status: promptready
voraussetzungen:
  - E1-F5b
  - E1-F9
---

# E1-F5c: Admin – Preisänderung und Löschen gesperrter Ware verbieten

## User Story
Als Admin darf ich Preis und Löschung einer Ware nicht ändern, solange sie gesperrt ist (Bestellung läuft). Nutzen: Preis und Verfügbarkeit ändern sich nicht während einer laufenden Bestellung.

## Aufgaben
### 1. Änderungsregel
- [ ] „Gesperrt“ = `lockedUntil` in der Zukunft (Clock, E1-F9); abgelaufene Sperre = frei
- [ ] `PUT /api/v1/admin/waren/{id}` auf gesperrter Ware: Preis im Body ≠ aktueller Preis → 409 Problem Details
- [ ] `PUT` auf gesperrter Ware mit gleichem Preis: andere Felder änderbar
- [ ] `DELETE /api/v1/admin/waren/{id}` auf gesperrter Ware → 409 Problem Details
- [ ] Soft-gelöschte oder unbekannte Ware: `PUT`/`DELETE` → 404 (E1-F5b, unverändert)
- [ ] Prüfung in `WarePflege` (`aendern`/`loeschen`), neben bestehender Prüfung `verkauft` → 409
- [ ] Hinweis in Fehlerdetail: Sperre endet am `lockedUntil` (60 min nach Bestellstart); vorzeitig aufheben per `POST /api/v1/admin/waren/{id}/freigeben` (E1-F10, Hinweis erst nach E1-F10 aufnehmen)
- [ ] Doku (OpenAPI, Controller-Texte) um 409-Fälle ergänzen
- [ ] Funktionstests: gesperrt + Preis geändert, gesperrt + Preis gleich, gesperrt + `DELETE`, Sperre abgelaufen, gelöscht

## Akzeptanzkriterien
- Gesperrte Ware, `PUT` mit geändertem Preis → 409 Problem Details, Ware unverändert
- Gesperrte Ware, `PUT` mit gleichem Preis und geänderten anderen Feldern → 200
- Gesperrte Ware, `DELETE` → 409 Problem Details, Ware nicht gelöscht
- Abgelaufene Sperre (`lockedUntil` ≤ jetzt, MockClock): Preisänderung und `DELETE` wie bei ungesperrter Ware
- Gelöschte Ware, `PUT`/`DELETE` → 404
- Ungesperrte Ware: Preisänderung und Löschen wie bisher
- Verkaufte Ware: weiter 409 `ware-verkauft` (Vorrang vor Sperre)
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- Admin darf Preis nicht ändern bei gesperrter Ware → User 2026-11-27
- Admin darf gesperrte Ware nicht löschen → 409 → User 2026-11-27
- Andere Felder gesperrter Ware bleiben änderbar → User 2026-11-27
- Preis gleich, andere Felder geändert → erlaubt (folgt aus Regel „nur Preisänderung verboten“)
- Löschen/Preis bei soft-gelöschter Ware → 404 wie bisher (E1-F5b) → User 2026-11-27
- E1-F5b bleibt unverändert (`finished`); Folge-Story → PO-Entscheidung
- Überholt in E1-F5b/E1-F5a: „Gesperrte Ware bleibt änderbar und löschbar“ (E1-F5b), Bool `locked` und Feld `kaeufer` (E1-F5a)
- Sperre setzt E1-F9 (Sperre hängt an Bestellung, `lockedUntil`) → Umsetzung nach E1-F9
- Bei Sperre vs. `verkauft`: `verkauft` zuerst (`ware-verkauft`) → PO-Entscheidung
- Wording: „Checkout“ → „Bestellung“ (Verweis `E1-F9-bestellung.md`) → User 2026-11-28
- Sperre 60 min (statt 30 min); Admin „freigeben“ wandert nach E1-F10 → User 2026-11-28
- Problem-Typ → eigener `/problems/ware-gesperrt` (409), `detail` nennt Grund (Preis / Löschen) → wie Empfehlung, User 2026-11-28

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: E1-F5c umsetzen: PUT (Preisänderung) und DELETE auf gesperrter Ware → 409 `/problems/ware-gesperrt`.
Vorab: Umsetzung erst nach E1-F9 (lockedUntil). Prüfreihenfolge in WarePflege: 404 (gelöscht/unbekannt), dann verkauft (`ware-verkauft`), dann gesperrt.
Vorgaben: „gesperrt“ = lockedUntil > Clock::now(); Fehlerdetail nennt lockedUntil; Hinweis auf „freigeben“ erst mit E1-F10.
Ablauf: Skill feature-umsetzen.
```
