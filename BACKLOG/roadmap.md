# Roadmap

## Epic 1: Warenkorb-System

**Ziel:** Ein Warenkorb-Backend auf Basis von Symfony, mit Benutzerverwaltung, Rollen und JWT-Authentifizierung.

**Tech-Stack:** siehe `CLAUDE.md`. Dazu gehören die Basis, Symfony-Komponenten wie Serializer, Validator, Security und Uid sowie Zusatzpakete für Refresh-Tokens, OpenAPI, CORS und Testdaten.

**API-Stil:** REST / RESTful mit eigenen Controllern und DTOs, ohne API Platform.

**Bestandteile (grob):**
- Aufbau Tech-Stack: Docker-Umgebung, Installation aller Komponenten, Qualitätswerkzeuge → `E1-F1-techstack-setup.md`
- User (Registrierung, Login, Profil)
- User-Rollen (Berechtigungen)
- JWT-Authentifizierung
- Warenkorb (Produkte hinzufügen, ändern, entfernen)

**Status:** In Planung

---

## Ideen / Vorschläge

- **REST/JSON-API als Kern**, plus Web-Frontend in Twig (Epic 2). Beide nutzen dieselben Application-Services, die Domänenlogik gibt es nur einmal.
- **Rollen:** `ROLE_USER` (eigener Warenkorb) und `ROLE_ADMIN` (Produkte und User verwalten). Symfony-Rollenhierarchie: `ROLE_ADMIN` erbt `ROLE_USER`.
- **Ein aktiver Warenkorb pro User.** Er wird beim ersten Hinzufügen automatisch angelegt.
- **Beträge als Integer in Cent**, nie als Float. Optional als eigenes Value Object `Money`.
- **Preis beim Hinzufügen in der Warenkorbposition speichern** (Snapshot). Dadurch sind spätere Preisänderungen nachvollziehbar.
- **API-Pfad `/api/v1/...`**. Fehler im einheitlichen JSON-Format, z. B. RFC 7807 Problem Details.
- **Kurzlebige JWTs** (z. B. 15 min) plus Refresh-Token über `gesdinet/jwt-refresh-token-bundle`.
- **Meilenstein-Reihenfolge:**
  1. Aufbau Tech-Stack: Docker/Compose, Symfony, Installation aller Komponenten, Qualitätswerkzeuge (→ `E1-F1-techstack-setup.md`)
  2. User-Entity, Registrierung, Login mit JWT
  3. Rollen und Zugriffsregeln (Voter/Access Control)
  4. Produktkatalog (Admin-CRUD, öffentliches Lesen)
  5. Warenkorb (hinzufügen, Menge ändern, entfernen, leeren, Summe berechnen)
  6. Web-Frontend mit Login (Epic 2)
  7. Optional: Checkout / Bestellung
- **Definition of Done:**
  - Umsetzung nach TDD
  - PHPUnit grün
  - PHPStan ohne Fehler
  - PHPCS (PSR-12) sauber
  - Review durch die Reviewer-Agents
  - Migration vorhanden
- **Backlog-Struktur:** Epic in `roadmap.md`. Features und User Stories als einzelne Dateien in `BACKLOG/`, z. B. `BACKLOG/E1-F2-user-login.md`.

---

## Epic 2: Web-Frontend (Warenkorb sichtbar machen, mit Login)

**Ziel:** Ein serverseitig gerendertes Web-Frontend im selben Symfony-Projekt. Nutzer können sich einloggen, Produkte ansehen und ihren Warenkorb verwalten.

**Variante A:** Twig + Symfony UX (Stimulus/Turbo) + AssetMapper. Kein Node, kein Build-Schritt.

**Architektur:**
- Zwei Firewalls:
  - `api` (`/api`): stateless, JWT
  - `main` (`/`): Session, Formular-Login (Standard-Authenticator), CSRF-Schutz
- Web-Controller rufen dieselben Application-Services wie die API-Controller auf. Sie nehmen nicht den HTTP-Umweg über die eigene API.
- Login-Throttling (Rate Limiter) gilt für beide Logins.

**Bestandteile (grob):**
- Aufbau Frontend-Stack: Twig, AssetMapper, Stimulus, Turbo, Basis-Layout → `E2-F1-frontend-setup.md`
- Login / Logout / Registrierung (Formulare)
- Produktliste und Produktdetail
- Warenkorb-Seite: Mengen ändern, entfernen, Summe anzeigen (Turbo Frames/Streams)
- Warenkorb-Anzeige im Header (Anzahl Positionen)
- Optional: Admin-Bereich für Produkte

**Status:** In Planung

---

## Offene Fragen

> Antworten bitte direkt unter die jeweilige Frage schreiben.

### 1. Ziel & Abgrenzung
- Was ist das Ziel: Lern-/Referenzprojekt, MVP oder produktiver Einsatz?
- ~~Nur eine API?~~ Entschieden: REST / RESTful API. Frontend mit Login: siehe Frage 8.
- Wo endet der Umfang: nur der Warenkorb, oder auch Checkout, Bestellung und Bezahlung?

### 2. User & Rollen
- Welche Rollen gibt es (z. B. `ROLE_USER`, `ROLE_ADMIN`, ggf. `ROLE_SHOP_MANAGER`)?
- Was darf welche Rolle? (Berechtigungsmatrix)
- Registrierung: Selbstregistrierung oder Anlage durch einen Admin? Gibt es eine E-Mail-Verifizierung?
- Welche Pflichtfelder hat ein User (E-Mail, Name, Adresse …)?
- Gibt es Passwort-Reset und Account-Sperre?

### 3. Authentifizierung (JWT)
- Wie lange ist ein Token gültig? Gibt es Refresh-Tokens?
- Wie läuft der Logout bzw. die Token-Invalidierung?
- Gibt es Gast-Zugriff ohne Login?

### 4. Produkte / Katalog
- Woher kommen die Produkte: eigene Verwaltung (CRUD durch Admin) oder fester Seed?
- Welche Attribute hat ein Produkt (Name, Preis, Beschreibung, Kategorie, Varianten)?
- Gibt es einen Lagerbestand, und soll er geprüft werden?

### 5. Warenkorb
- Hat jeder User genau einen aktiven Warenkorb?
- Gibt es einen Gast-Warenkorb, der beim Login übernommen wird?
- Welche Operationen gibt es: hinzufügen, Menge ändern, entfernen, leeren?
- Wird der Preis beim Hinzufügen eingefroren oder immer aktuell berechnet?
- Werden Steuern (MwSt.), Rabatte oder Gutscheine berücksichtigt?
- Gibt es mehrere Währungen?
- Gibt es Maximalmengen und ein Ablaufdatum für Warenkörbe?

### 6. Nicht-funktionale Anforderungen
- ~~Gibt es eine API-Dokumentation?~~ Entschieden: OpenAPI über `nelmio/api-doc-bundle`.
- Wie wird die API versioniert (`/api/v1`)?
- Wie werden Fehler formatiert?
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
- Welche Seiten gibt es: Login, Registrierung, Produktliste, Warenkorb, Admin-Bereich?
- Welches CSS-Framework wird verwendet?
