---
id: E1-F7
titel: Admin-Verwaltung von Customern (CRUD)
epic: E1
status: Offen
voraussetzungen:
  - E1-F2
  - E1-F4
---

# E1-F7: Admin-Verwaltung von Customern (CRUD)

## User Story
Als Admin will ich Customer über die API verwalten (Liste, Detail, Anlegen, Ändern, Soft-Löschen). Nutzen: Support und Datenpflege ohne direkten DB-Zugriff.

## Aufgaben

### 1. Grundsätze
- [ ] REST unter `/api/v1/admin/customers`, eigene Controller + DTOs, keine API Platform
- [ ] Zugriff nur mit Admin-JWT (Admin-Firewall E1-F4); keine Rollen, keine Voter
- [ ] Ohne Token oder mit Customer-JWT → 401
- [ ] Fehler als Problem Details wie E1-F2; Eingabe per `#[MapRequestPayload]` / `#[MapQueryString]` + Validator
- [ ] `/api/v1/me`-Routen bleiben nur für Customer (Admin-JWT dort 401)
- [ ] OpenAPI (`nelmio/api-doc-bundle`), Gruppe „Admin“

### 2. Endpoints
- [ ] `GET /api/v1/admin/customers`: Liste, paginiert (`page`, `limit`; Default 20, max. 100; ungültig → 422), Antwort `items`/`page`/`limit`/`total`
- [ ] `GET /api/v1/admin/customers/{id}`: Detail
- [ ] `POST /api/v1/admin/customers`: anlegen → 201 + `Location`
- [ ] `PUT /api/v1/admin/customers/{id}`: ändern → 200
- [ ] `DELETE /api/v1/admin/customers/{id}`: Soft Delete → 204
- [ ] Unbekannte ID → 404
- [ ] Antworten ohne Passwort-Hash und ohne Token-Daten
- [ ] Gelöschte Customer: Sichtbarkeit in Liste/Detail → offene Frage

### 3. Fachregeln
- [ ] Validierung der Felder wie E1-F2 (E-Mail, Anrede, Vorname, Nachname, Geburtstag)
- [ ] E-Mail eindeutig → Duplikat 422
- [ ] Soft Delete wie E1-F2/E1-F3 (Customer-Löschung): Auswirkung auf Refresh-Tokens und `kaeufer`-Referenz an `Ware` beachten
- [ ] Weitere Regeln → offene Fragen

## Akzeptanzkriterien
- Liste, Detail, Anlegen, Ändern, Soft-Löschen funktionieren mit Admin-JWT (Funktionstests je Endpoint)
- Ohne Token / Customer-JWT → 401
- Ungültige Eingaben, Duplikat-E-Mail → 422 Problem Details
- Unbekannte ID → 404
- Antwort enthält nie Passwort-Hash
- Pagination validiert (422)
- Gelöschter Customer kann sich nicht mehr einloggen
- Waren mit `kaeufer` = gelöschter Customer bleiben lesbar
- OpenAPI enthält Endpoints
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- Admin darf Customer per CRUD verwalten; `/me`-Routen nur für Customer → User-Vorgabe 2026-11-26
- Pfad `/api/v1/admin/customers` → User-Vorgabe
- PO-Entscheidung: Pagination wie E1-F5b/E1-F6

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

- **Passwort beim Anlegen:** Wie bekommt ein angelegter Customer sein Passwort? (Optionen: A Admin setzt Passwort im Body / B kein Passwort, Customer erhält Reset-Mail zum Setzen / C Admin wählt A oder B)
- **Passwort ändern:** Darf Admin per `PUT` das Passwort eines Customers setzen? (Optionen: A ja / B nein, nur Reset-Mail auslösen / C beides)
- **Reset auslösen:** Eigener Endpoint `POST /api/v1/admin/customers/{id}/passwort-reset`? (Optionen: A ja / B nein)
- **E-Mail ändern:** Darf Admin E-Mail ohne Bestätigung ändern? (Optionen: A ja, sofort wirksam, Verifizierungsstatus bleibt / B ja, Bestätigungsmail an neue Adresse wie E1-F2 / C nein)
- **Verifizierungsstatus:** Darf Admin `verifiziert` setzen (anlegen/ändern)? (Optionen: A ja, Feld im Body / B nein, nur über Bestätigungsmail / C nur beim Anlegen)
- **Mail beim Anlegen:** Bestätigungsmail bei Anlegen durch Admin? (Optionen: A ja, wenn nicht verifiziert / B nein)
- **Gelöschte Customer:** Sichtbarkeit und Reaktivierung? (Optionen: A nicht in Liste, Detail 404, kein Undelete / B Filter `?geloescht=true`, Detail 200 wie E1-F5b, kein Undelete / C wie B plus Reaktivierung per `POST .../{id}/wiederherstellen`)
- **Sperren:** Admin-Sperre ohne Löschen (Account sperren)? (Optionen: A nein, nur Soft Delete / B ja, Feld `gesperrt`)
- **Löschen mit Refresh-Tokens:** Beim Soft Delete alle Refresh-Tokens des Customers ungültig machen? (Optionen: A ja / B nein)
