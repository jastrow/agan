# Roadmap

## Epic 1: Warenkorb-System

**Ziel:** Ein Warenkorb-Backend auf Basis von Symfony, mit Customer-Verwaltung, Zugang für Customer (ohne Rollen) und JWT-Authentifizierung.

**Tech-Stack:** siehe `CLAUDE.md`. Dazu gehören die Basis, Symfony-Komponenten wie Serializer, Validator, Security und Uid sowie Zusatzpakete für Refresh-Tokens, OpenAPI, CORS und Testdaten.

**API-Stil:** REST / RESTful mit eigenen Controllern und DTOs, ohne API Platform.

**Bestandteile (grob):**
- Aufbau Tech-Stack: Docker-Umgebung, Installation aller Komponenten, Qualitätswerkzeuge → `E1-F1-techstack-setup.md`
- Customer (Registrierung, Login, Kontoverwaltung, Profil) → `E1-F2-customer.md`
- Customer-Härtung und offene Entscheidungen aus E1-F2 → `E1-F3-customer-haertung.md`
- Admin: eigene Benutzergruppe unabhängig von Customer (keine Rolle am Customer) → `E1-F4-admin.md`
- Waren-Entities: gemeinsame Stammdaten (Warentyp, Hersteller, Modell, Version, Farbe, Zustand), Einzelstücke, Beispiel Smartphone → `E1-F5a-waren-entities.md` (`E1-F5-waren.md` aufgeteilt, nur Hinweis)
- Waren-Pflege-API: volles CRUD unter `/api/v1/admin` (nur Admin) → `E1-F5b-waren-pflege-api.md`
- Katalog-API: öffentliches Lesen von Waren und Stammdaten, Admin-JWT ebenfalls akzeptiert → `E1-F6-katalog-api.md`
- Admin-Customer-Verwaltung: CRUD auf Customer unter `/api/v1/admin/customers` → `E1-F7-admin-customer-verwaltung.md`
- JWT-Authentifizierung
- Warenkorb (Produkte hinzufügen, ändern, entfernen)

**Status:** In Planung

---

## Ideen / Vorschläge

- **REST/JSON-API als Kern**, plus Web-Frontend in Twig (Epic 2). Beide nutzen dieselben Application-Services, die Domänenlogik gibt es nur einmal.
- **Keine Rollen** (entschieden): keine `ROLE_*`-Rollen, keine Rollenhierarchie. Zugriff = als Customer angemeldet. Objektbezogene Rechte (z. B. eigener Warenkorb) per Voter.
- **Ein aktiver Warenkorb pro Customer.** Er wird beim ersten Hinzufügen automatisch angelegt.
- **Beträge als Integer in Cent**, nie als Float. Optional als eigenes Value Object `Money`.
- **Preis beim Hinzufügen in der Warenkorbposition speichern** (Snapshot). Dadurch sind spätere Preisänderungen nachvollziehbar.
- **API-Pfad `/api/v1/...`**. Fehler im einheitlichen JSON-Format, Problem Details nach RFC 9457 (entschieden in `E1-F2-customer.md`).
- **Kurzlebige JWTs** (z. B. 15 min) plus Refresh-Token über `gesdinet/jwt-refresh-token-bundle`.
- **Meilenstein-Reihenfolge:**
  1. Aufbau Tech-Stack: Docker/Compose, Symfony, Installation aller Komponenten, Qualitätswerkzeuge (→ `E1-F1-techstack-setup.md`)
  2. Customer-Entity, Registrierung, Login mit JWT (→ `E1-F2-customer.md`)
  3. Produktkatalog (öffentliches Lesen)
  4. Warenkorb (hinzufügen, Menge ändern, entfernen, leeren, Summe berechnen)
  5. Web-Frontend mit Login (Epic 2)
  6. Optional: Checkout / Bestellung
- **Definition of Done:**
  - Umsetzung nach TDD
  - PHPUnit grün
  - PHPStan ohne Fehler
  - PHPCS (PSR-12) sauber
  - Review durch die Reviewer-Agents
  - Migration vorhanden
- **Backlog-Struktur:** Epic in `roadmap.md`. Features und User Stories als einzelne Dateien in `BACKLOG/`, z. B. `BACKLOG/E1-F2-customer.md`.

---

## Epic 2: Web-Frontend (Warenkorb sichtbar machen, mit Login)

**Ziel:** Ein serverseitig gerendertes Web-Frontend im selben Symfony-Projekt. Customer können sich einloggen, Produkte ansehen und ihren Warenkorb verwalten.

**Variante A:** Twig + Symfony UX (Stimulus/Turbo) + AssetMapper. Kein Node, kein Build-Schritt.

**Architektur:**
- Zwei Firewalls:
  - `api` (`/api`): stateless, JWT
  - `main` (`/`): Session, Formular-Login (Standard-Authenticator), CSRF-Schutz, Customer-Provider
- Web-Controller rufen dieselben Application-Services wie die API-Controller auf. Sie nehmen nicht den HTTP-Umweg über die eigene API.
- Login-Throttling (Rate Limiter) gilt für beide Logins.

**Bestandteile (grob):**
- Aufbau Frontend-Stack: Twig, AssetMapper, Stimulus, Turbo, Basis-Layout → `E2-F1-frontend-setup.md`
- Login / Logout / Registrierung (Formulare)
- Produktliste und Produktdetail
- Warenkorb-Seite: Mengen ändern, entfernen, Summe anzeigen (Turbo Frames/Streams)
- Warenkorb-Anzeige im Header (Anzahl Positionen)

**Status:** In Planung

---

## Offene Fragen

> Antworten bitte direkt unter die jeweilige Frage schreiben.

### 1. Ziel & Abgrenzung
- Was ist das Ziel: Lern-/Referenzprojekt, MVP oder produktiver Einsatz?
- ~~Nur eine API?~~ Entschieden: REST / RESTful API. Frontend mit Login: siehe Frage 8.
- Wo endet der Umfang: nur der Warenkorb, oder auch Checkout, Bestellung und Bezahlung?

### 2. Customer
- ~~Welche Rollen gibt es?~~ Entschieden: keine Rollen.
- ~~Berechtigungsmatrix nach Rollen?~~ Entfällt: Zugriff = als Customer angemeldet; objektbezogene Rechte per Voter.
- ~~Registrierung: Selbstregistrierung? E-Mail-Verifizierung?~~ Entschieden: Selbstregistrierung mit E-Mail-Bestätigung (`E1-F2-customer.md`).
- ~~Welche Pflichtfelder hat ein Customer?~~ Entschieden: E-Mail, Passwort, Anrede, Vorname, Nachname, Geburtstag (`E1-F2-customer.md`).
- Gibt es Passwort-Reset und Account-Sperre?

### 3. Authentifizierung (JWT)
- Wie lange ist ein Token gültig? Gibt es Refresh-Tokens?
- Wie läuft der Logout bzw. die Token-Invalidierung?
- Gibt es Gast-Zugriff ohne Login?

### 4. Produkte / Katalog
- Woher kommen die Produkte: Seed / Fixtures oder andere Quelle?
- Welche Attribute hat ein Produkt (Name, Preis, Beschreibung, Kategorie, Varianten)?
- Gibt es einen Lagerbestand, und soll er geprüft werden?

### 5. Warenkorb
- Hat jeder Customer genau einen aktiven Warenkorb?
- Gibt es einen Gast-Warenkorb, der beim Login übernommen wird?
- Welche Operationen gibt es: hinzufügen, Menge ändern, entfernen, leeren?
- Wird der Preis beim Hinzufügen eingefroren oder immer aktuell berechnet?
- Werden Steuern (MwSt.), Rabatte oder Gutscheine berücksichtigt?
- Gibt es mehrere Währungen?
- Gibt es Maximalmengen und ein Ablaufdatum für Warenkörbe?

### 6. Nicht-funktionale Anforderungen
- ~~Gibt es eine API-Dokumentation?~~ Entschieden: OpenAPI über `nelmio/api-doc-bundle`.
- Wie wird die API versioniert (`/api/v1`)?
- ~~Wie werden Fehler formatiert?~~ Entschieden: `application/problem+json` nach RFC 9457 (`E1-F2-customer.md`).
- Gibt es eine Testabdeckung als Ziel, und welches PHPStan-Level gilt?
- Ist Logging oder Auditing gewünscht?
- Welche Anforderungen gelten für Security und DSGVO (z. B. Datenlöschung)?

### 7. Vorgehen & Meilensteine
- Passt die vorgeschlagene Meilenstein-Reihenfolge?
- Passt die vorgeschlagene Definition of Done?
- Passt die Granularität (Epic → Features → User Stories als einzelne Dateien in `BACKLOG/`)?

### 8. Frontend (Warenkorb sichtbar machen, mit Login)
- ~~Welche Variante?~~ Entschieden: **Variante A**, Twig + Symfony UX (Stimulus/Turbo) + AssetMapper im selben Projekt (siehe Epic 2).
- ~~JWT im Browser?~~ Entfällt: Das Web-Frontend nutzt Session-Login, JWT gilt nur für die API.
- ~~Domain / CORS?~~ Gleiche Domain, kein CORS fürs Web-Frontend nötig.
- Welche Seiten gibt es: Login, Registrierung, Produktliste, Warenkorb?
- Welches CSS-Framework wird verwendet?
