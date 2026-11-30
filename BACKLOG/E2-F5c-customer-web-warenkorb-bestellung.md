---
id: E2-F5c
titel: Customer-Web Warenkorb und Bestellung (inkl. Übernahme beim Login)
epic: E2
status: promptready
voraussetzungen:
  - E2-F5a
  - E1-F8
  - E1-F9
  - E1-F15
  - E2-F3
  - E2-F4
---

# E2-F5c: Customer-Web Warenkorb und Bestellung

Teil 3 von 3 der aufgeteilten Story E2-F5. Setzt Login aus `E2-F5a-customer-web-auth.md` voraus.

## User Story
Als angemeldeter Customer will ich im Web meinen Warenkorb nutzen und bestellen. Nutzen: Kaufprozess ohne API-Client; Gast-Warenkorb geht beim Login nicht verloren.

## Ist-Stand
- Login-Listener `WarenkorbUebernahmeBeimLogin` (E1-F8) existiert und greift auf Firewall `main`; Flash-Anzeige liegt in F5a.
- Gast-Warenkorb (E2-F3) und Gast-Bestellung (E2-F4) im Web vorhanden.
- API: DB-Warenkorb `/api/v1/me/warenkoerbe…` (E1-F15), Bestellung `/api/v1/me/bestellungen…`.
- Domänen-Exceptions in `App\Warenkorb`/`App\Bestellung` implementieren API-Problem-Typen; E2-F4 fängt bereits die konkreten Exceptions im Web.

## Aufgaben

### 1. Customer-Warenkorb im Web
- [ ] Bestehende Warenkorb-Seiten (E2-F3) nutzen bei angemeldetem Customer den DB-Warenkorb (Services E1-F8/E1-F15) statt der Session
- [ ] UI zeigt genau einen aktiven Warenkorb (kein Listen-/Mehrfach-Warenkorb-UI); wird beim ersten Hinzufügen angelegt
- [ ] Hinzufügen, Entfernen, Leeren, Tauschen, Header-Badge wie Gast (E2-F3)
- [ ] Übernahme Gast → DB beim Login: Verhalten gemäß E1-F8, Listener unverändert; Anzeige Flash `warenkorb_uebernahme_abgelehnt` (aus F5a) prüfen

### 2. Customer-Bestellung im Web
- [ ] Bestell-Seiten (E2-F4: Start mit Sperre, Übersicht, Abschließen, Abbrechen, Bestätigung) für angemeldeten Customer mit DB-Warenkorb (Services E1-F9, wie `/api/v1/me/bestellungen…`)
- [ ] Gast-Rate-Limit je IP gilt nur für Gast
- [ ] Voter: nur eigene Bestellung/eigener Warenkorb
- [ ] Domänen-Exceptions im Controller auf Flash/Fehlerseiten mappen (keine API-Problem-Typen im Web)

### 3. Security
- [ ] `access_control`: Customer-Bestellpfade nur angemeldet, falls nicht bereits für Gast offen; Gast-Pfade bleiben öffentlich

### 4. Tests
- [ ] WebTestCase: Customer legt Ware in DB-Warenkorb, entfernt, leert, tauscht
- [ ] Login übernimmt Gast-Warenkorb; abgelehnte Ware → Flash sichtbar
- [ ] Customer bestellt: Start, Abschließen, Abbrechen; Sperre gesetzt
- [ ] Fremde Bestellung/fremder Warenkorb → 403/404
- [ ] Codeception-Acceptance (WebDriver): Gast-Warenkorb → Login → Bestellung abschließen
- [ ] Bestehende Tests (inkl. Gast-Flows) grün

## Akzeptanzkriterien
- Angemeldeter Customer nutzt DB-Warenkorb in denselben Seiten wie Gast (hinzufügen, entfernen, leeren, tauschen).
- Login übernimmt Gast-Warenkorb; abgelehnte Waren als Flash sichtbar.
- Angemeldeter Customer kann bestellen (Start, Abschließen, Abbrechen); Sperre wie E1-F9.
- Zugriff nur auf eigene Daten (Voter).
- Gast-Flows unverändert.
- Keine Rollen, keine neue Komponente außerhalb Tech-Stack.
- `composer test`, `composer stan`, `composer cs`, `lint:container`, `lint:twig` grün.

## Nicht in dieser Story
- Bestellhistorie „Meine Bestellungen“: API hat keinen Listen-Endpunkt → Folgestory (API-Liste + Web-Seite), später anlegen.

## Entscheidungen
- Aufteilung → B (User: „machs in 3 (B)“)
- Customer-Warenkorb im Web → ein aktiver Warenkorb in UI; Übernahme gemäß E1-F8 → Empfehlung PO, vom User nicht beantwortet
- Bestellhistorie → Folgestory, später anlegen (User: „folgestory“)
- Customer-Web-Bestellung → in dieser Story (E2-F4)

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Bestehende Web-Warenkorb- und Bestellseiten (E2-F3/E2-F4) für angemeldete Customer auf DB-Warenkorb und Customer-Bestellung erweitern.

VORAB / RISIKEN
- E2-F5a muss umgesetzt sein (Login auf Firewall `main`).
- Vor Start prüfen, wie WarenkorbService/Bestellservice für Gast (Session) und Customer (DB) getrennt sind; vorhandene Services aus E1-F8/E1-F15/E1-F9 wiederverwenden, keine Logik duplizieren.
- Gast-Flows dürfen sich nicht ändern (Regressionstests).

VORGABEN
- Controller wählen je Authentifizierungsstatus Gast- oder Customer-Service; konkrete Domänen-Exceptions fangen wie in E2-F4.
- Keine Mehrfach-Warenkorb-UI.

ABLAUF
Skill `feature-umsetzen`.
```
