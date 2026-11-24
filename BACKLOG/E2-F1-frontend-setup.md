---
id: E2-F1
titel: Aufbau Frontend-Stack (Variante A)
epic: E2
status: Offen
voraussetzungen:
  - E1-F1
  - User und Login aus Epic 1 vorhanden
---

# E2-F1: Aufbau Frontend-Stack (Variante A)

## User Story
Als Entwickler möchte ich ein serverseitig gerendertes Frontend-Grundgerüst mit Session-Login. So kann ich die Seiten für Produkte und Warenkorb darauf aufbauen.

## Aufgaben

### 1. Installation
- [ ] `symfony/twig-bundle`, `symfony/form`, `symfony/asset-mapper`, `symfony/stimulus-bundle`, `symfony/ux-turbo` installieren
- [ ] CSS-Framework einbinden (siehe offene Fragen)
- [ ] Basis-Layout `base.html.twig`: Navigation, Login-Status, Warenkorb-Badge, Flash-Messages

### 2. Security / Login
- [ ] Zweite Firewall `main` für `/`: Session-basiert, `form_login`, `logout`
- [ ] Bestehende Firewall `api` (`/api`) bleibt unverändert stateless mit JWT
- [ ] CSRF-Schutz für Login und alle Formulare
- [ ] Login-Throttling über den Rate Limiter
- [ ] Seiten: Login, Logout, Registrierung (Formular nutzt dieselbe Registrierungslogik wie die API)
- [ ] `access_control`: Warenkorb nur für `ROLE_USER`, Admin-Bereich nur für `ROLE_ADMIN`

### 3. Grundseiten
- [ ] Startseite / Produktliste (öffentlich)
- [ ] Warenkorb-Seite (Gerüst; Inhalte folgen in einer eigenen Story)
- [ ] Fehlerseiten 403, 404, 500

### 4. Tests
- [ ] Funktionale Tests mit `WebTestCase`: Login ok, Login falsch, Logout, Zugriffsschutz
- [ ] Prüfen, dass die API weiter nur mit JWT erreichbar ist und keine Session-Cookies annimmt

## Akzeptanzkriterien
- Ohne Login leitet `/warenkorb` (bzw. `/cart`) auf den Login weiter.
- Nach dem Login sieht der User seinen Namen und das Warenkorb-Badge im Header.
- Logout beendet die Session.
- Die API unter `/api` bleibt unabhängig davon stateless (JWT).
- PHPUnit, PHPStan und PHPCS laufen fehlerfrei.

## Offene Fragen
> Antworten bitte direkt unter die Frage schreiben.

- **CSS-Framework:** Bootstrap, Pico.css, Tailwind (über `symfonycasts/tailwind-bundle`, ohne Node) oder eigenes CSS?
bootstrap
- **Sprache der URLs und Seiten:** Deutsch (`/warenkorb`) oder Englisch (`/cart`)? Ist Mehrsprachigkeit (Translation) gewünscht?
deutsch
- **„Angemeldet bleiben“ (`remember_me`)?**
ja
- **Admin-Bereich:** selbst bauen oder EasyAdmin? EasyAdmin wäre eine neue Komponente und braucht deine Zustimmung.
verwende easyadmin
