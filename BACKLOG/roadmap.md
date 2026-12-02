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
- Admin darf Preis ändern und Löschen bei gesperrter Ware nicht (409; Folge von E1-F5b, nach Bestellung E1-F9) → `E1-F5c-admin-preis-sperre.md`
- Katalog-API: öffentliches Lesen von Waren und Stammdaten, Admin-JWT ebenfalls akzeptiert → `E1-F6-katalog-api.md`
- Admin-Customer-Verwaltung: CRUD auf Customer unter `/api/v1/admin/customers` → `E1-F7-admin-customer-verwaltung.md`
- JWT-Authentifizierung
- Warenkorb (hinzufügen, entfernen, leeren, anzeigen): Customer in DB, Gast in Session, Übernahme Session → DB beim Web-Login (API-Login bleibt stateless, keine Übernahme), Service-Ebene ohne Web-Seiten → `E1-F8-warenkorb.md`
- Bestellung: Customer per API (JWT, DB-Warenkorb) und Web, Gast nur per Web (Session-Warenkorb), gemeinsamer Application-Service, Sperre der Einzelstücke (nur hier, 60 min); Demo-Umfang ohne Personendaten, Zahlung, Mail; keine Gast-API-Routen; Web-Seiten in Epic 2 → `E1-F9-bestellung.md`
- Aufräumen: Cronjob löscht abgelaufene Bestellungen und Warenkörbe, Admin „Sperre freigeben“, Löschkonzept → `E1-F10-aufraeumen-cronjob.md`
- Warenkorb: Variante tauschen = Katalog-Filter `version` an `GET /api/v1/waren`; Tauschen im Frontend per Hinzufügen + Entfernen (E1-F8) → `E1-F11-warenkorb-ware-tauschen.md`
- Postman: importierbare Collection + Environment für alle `/api/v1`-Endpunkte, JWT-Weitergabe per Script, öffentliche Demo-Zugänge (nur dev) → `E1-F12-postman.md`
- Tests mit Codeception: TechStack-Erweiterung (CLAUDE.md, Rules), Installation, Acceptance-Suite (WebDriver), Integration in `composer test` und `gates.sh` → `E1-F13-codeception.md`
- Codeception-Nacharbeit: Minor-Befunde aus Review E1-F13 (Kopplungskommentare, Absicherung `AcceptanceDatenbank`, `test:codecept` mit `@test-setup`, Deprecation-Verursacher) → `E1-F14-codeception-nacharbeit.md`
- Programmcode ins Englische: Umbenennung aller Bezeichner (Code, Tests, Templates, Config, DB, API) mit Prüfung auf sinnvolle Namen, Mapping im Glossar → `E1-F16-code-englisch.md`

**Status:** In Planung

---

## Ideen / Vorschläge

- **REST/JSON-API als Kern**, plus Web-Frontend in Twig (Epic 2). Beide nutzen dieselben Application-Services, die Domänenlogik gibt es nur einmal.
- **Keine Rollen** (entschieden): keine `ROLE_*`-Rollen, keine Rollenhierarchie. Zugriff = als Customer angemeldet. Objektbezogene Rechte (z. B. eigener Warenkorb) per Voter.
- **Ein aktiver Warenkorb pro Customer.** Er wird beim ersten Hinzufügen automatisch angelegt.
- **Idee (später):** Konto nach Gastbestellung anlegen, Gastbestellungen einem Konto zuordnen.
- **Beträge als Integer in Cent**, nie als Float. Optional als eigenes Value Object `Money`.
- **Preis beim Hinzufügen in der Warenkorbposition speichern** (Snapshot). Dadurch sind spätere Preisänderungen nachvollziehbar.
- **API-Pfad `/api/v1/...`**. Fehler im einheitlichen JSON-Format, Problem Details nach RFC 9457 (entschieden in `E1-F2-customer.md`).
- **Kurzlebige JWTs** (z. B. 15 min) plus Refresh-Token über `gesdinet/jwt-refresh-token-bundle`.
- **Meilenstein-Reihenfolge:**
  1. Aufbau Tech-Stack: Docker/Compose, Symfony, Installation aller Komponenten, Qualitätswerkzeuge (→ `E1-F1-techstack-setup.md`)
  2. Customer-Entity, Registrierung, Login mit JWT (→ `E1-F2-customer.md`)
  3. Produktkatalog (öffentliches Lesen)
  4. Warenkorb (hinzufügen, entfernen, leeren, Summe berechnen; kein Editieren/keine Menge, Einzelstücke)
  5. Web-Frontend mit Login (Epic 2)
  6. Optional: Bestellung (→ `E1-F9-bestellung.md`)
- **Definition of Done:**
  - Umsetzung nach TDD
  - PHPUnit grün
  - Codeception Acceptance grün
  - PHPStan ohne Fehler
  - PHPCS (PSR-12) sauber
  - Review durch die Reviewer-Agents
  - Migration vorhanden
- **Backlog-Struktur:** Epic in `roadmap.md`. Features und User Stories als einzelne Dateien in `BACKLOG/`, z. B. `BACKLOG/E1-F2-customer.md`.

---

## Epic 2: Web-Frontend (Warenkorb sichtbar machen, mit Login)

**Ziel:** Ein serverseitig gerendertes Web-Frontend im selben Symfony-Projekt (Bootstrap 5, Twig). Admin-Weboberfläche mit Login für Waren-CRUD; öffentlicher Shop mit Gast-Warenkorb (anlegen, entfernen, Variante tauschen). Customer-Web-Login, Kundenbereich und Customer-Bestellung: E2-F5a–c.

**Variante A:** Twig + Symfony UX (Stimulus/Turbo) + AssetMapper. Kein Node, kein Build-Schritt.

**Architektur:**
- Firewalls:
  - API-Firewalls (`/api`): stateless, JWT
  - `admin` (`/admin`): Session, Formular-Login, CSRF, Provider `admin` (E2-F2)
  - Shop und Gast-Warenkorb: E2-F3
  - `main` (`/`): Session, Gast-Warenkorb, Provider `customer_by_email`; Customer-Formular-Login in E2-F5a
- Web-Controller rufen dieselben Application-Services wie die API-Controller auf. Sie nehmen nicht den HTTP-Umweg über die eigene API.
- Login-Throttling (Rate Limiter) gilt für beide Logins.

**Bestandteile (grob):**
- E2-F1 Installation + Grundkonfiguration: Twig, Form, AssetMapper, Stimulus, Turbo, Bootstrap, Firewall `main`-Gerüst, Swagger-UI → `E2-F1-frontend-setup.md`
- E2-F2 Admin-Weboberfläche: Basis-Layout, Entkopplung `WarePflege`, Firewall `admin` + Login, Admin-Waren-CRUD → `E2-F2-admin.md`
- E2-F3 Shop und Gast-Warenkorb: öffentliche Warenliste/Detail, Warenkorb-Seite (hinzufügen, entfernen, leeren, Tauschen, Badge im Header; keine Mengen) → `E2-F3-shop.md`
- E2-F4 Bestellung im Web (Demo): Gast bestellt aus Session-Warenkorb (Start mit Sperre, Übersicht, Abschließen, Abbrechen, Bestätigung), nutzt Services aus E1-F9; keine Mail, keine Zahlung → `E2-F4-bestellung-web.md`
- E2-F5a Customer-Web-Auth: Entkopplung `App\Customer` von `App\Api`, Registrierung, E-Mail-Bestätigung, Login/Logout (`remember_me` 30 Tage), Passwort vergessen, Header, Fehlerseiten → `E2-F5a-customer-web-auth.md` (`E2-F5-customer-web-login.md` aufgeteilt, nur Hinweis)
- E2-F5b Mein Konto: Profil, E-Mail-Änderung, Passwort, Konto löschen → `E2-F5b-customer-web-konto.md`
- E2-F5c Customer-Warenkorb und -Bestellung im Web inkl. Übernahme beim Login → `E2-F5c-customer-web-warenkorb-bestellung.md`
- Später: Bestellhistorie „Meine Bestellungen“ (API-Liste + Web-Seite), Folgestory noch nicht angelegt
- Warenkorb-Seiten und Header nutzen Gast-Warenkorb (Session, Firewall `main`) und Merge beim Web-Login; Services `SessionWarenkorb`, `Übernahme` und Login-Listener liegen in `E1-F8-warenkorb.md` (nicht Epic 2)
- Bestellungs-Seiten und Web-Controller für Gast (Session, `SessionBestellung`) und Customer, nutzen Services aus `E1-F9-bestellung.md`; Gast-Rate-Limiting (je IP) im Web-Controller

**Status:** In Planung

---

## Offene Fragen

> Antworten bitte direkt unter die jeweilige Frage schreiben.

### 1. Ziel & Abgrenzung
- Was ist das Ziel: Lern-/Referenzprojekt, MVP oder produktiver Einsatz?
- ~~Nur eine API?~~ Entschieden: REST / RESTful API. Frontend mit Login: siehe Frage 8.
- Wo endet der Umfang: nur der Warenkorb, oder auch Bestellung (Zahlungsabwicklung bleibt außerhalb)?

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
- ~~Hat jeder Customer genau einen aktiven Warenkorb?~~ Entschieden: ja, genau einer (`E1-F8-warenkorb.md`).
- ~~Gibt es einen Gast-Warenkorb, der beim Login übernommen wird?~~ Entschieden: Gast-Warenkorb im Web in der Session, bei API-Clients beim Client; kein Gast-Warenkorb in der DB. Beim Web-Login Merge der Session in den DB-Warenkorb (keine Übernahme beim API-Login, keine `wareIds`), alles in E1-F8 (`E1-F8-warenkorb.md`). Gastbestellung ohne Konto möglich (`E1-F9-bestellung.md`).
- ~~Welche Operationen gibt es: hinzufügen, Menge ändern, entfernen, leeren?~~ Entschieden: hinzufügen, entfernen, leeren, anzeigen. Kein Editieren/keine Menge (Einzelstücke).
- ~~Wird der Preis beim Hinzufügen eingefroren oder immer aktuell berechnet?~~ Entschieden: Snapshot, Abweichung wird angezeigt.
- Werden Steuern (MwSt.), Rabatte oder Gutscheine berücksichtigt?
- Gibt es mehrere Währungen?
- ~~Gibt es Maximalmengen und ein Ablaufdatum für Warenkörbe?~~ Entschieden: max. 50 Positionen, kein Ablauf (`E1-F8-warenkorb.md`; kein Gast-Warenkorb im Backend, daher kein Gast-Ablauf).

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
- ~~Welche Seiten gibt es?~~ Entschieden: Admin-Login, Admin-Warenliste/-Formular, öffentliche Warenliste/Detail, Warenkorb (E2-F2, E2-F3). Customer-Login, Registrierung, Bestellseiten später.
- ~~Welches CSS-Framework wird verwendet?~~ Entschieden: Bootstrap 5, kein jQuery.
