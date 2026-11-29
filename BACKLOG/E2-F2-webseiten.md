---
id: E2-F2
titel: Webseiten (Layout, Admin-Waren-CRUD, Shop, Gast-Warenkorb, Tauschen)
epic: E2
status: promptready
voraussetzungen:
  - E2-F1
  - E1-F4
  - E1-F5b
  - E1-F5c
  - E1-F6
  - E1-F8
  - E1-F11
---

# E2-F2: Webseiten (Layout, Admin-Waren-CRUD, Shop, Gast-Warenkorb, Tauschen)

## User Story
Als Admin will ich mich im Web einloggen und Waren auflisten, anlegen, bearbeiten und löschen. Als Gast will ich Waren ansehen, in den Warenkorb legen, dort entfernen oder gegen eine Variante derselben Version tauschen. Nutzen: Shop und Pflege ohne API-Client nutzbar.

## Umsetzung abschnittsweise
Reihenfolge: A Layout → B Admin → C Shop → D Warenkorb. Jeder Abschnitt einzeln testbar und prüfbar.

## Aufgaben

### A. Basis-Layout (auf E2-F1)
- [ ] `base.html.twig`: Navbar (Bootstrap), Link Shop (`/`), Link Warenkorb mit Badge (Anzahl Positionen), Admin-Link (`/admin/waren`)
- [ ] Bereich für Flash-Messages (Bootstrap-Alerts, Typen success/warning/danger)
- [ ] Badge per Turbo Stream aktualisierbar (Zielelement mit fester ID)
- [ ] Kein Customer-Login-Link, kein „Zur Kasse“
- [ ] Badge-Anzahl: Twig-Extension, `count(SessionWarenkorb::positionen())`
- [ ] Preisformat: Twig-Filter `preis` (Twig-Extension), Cent → „1.234,56 €“ per `number_format` (kein symfony/intl, kein neues Paket)
- [ ] Formular-Theme Bootstrap 5 (`form_themes: bootstrap_5_layout.html.twig`)
- [ ] Eingebaute Form-Meldungen (CSRF ungültig, `invalid_message`) in Formularen deutsch setzen

### B. Admin-Bereich
**Entkopplung `WarePflege`**
- [ ] Neutrales Eingabeobjekt `App\Ware\Pflege\WareEingabe`; `WarePflege::anlegen/aendern` nehmen es statt `App\Api\V1\Request\Admin\WareRequest`
- [ ] API-`WareRequest` bildet auf `WareEingabe` ab; Web-Form ebenso
- [ ] Domänen-Fehler ohne API-Bezug: `WarePflege` und `Referenzen` ohne `App\Api\Problem\Feldfehler` (neutrales Pendant im Namespace `App\Ware`); `WareGesperrt`, `WareVerkauft` ohne API-Problem-Interfaces (heute `ProblemDetailsErweiterungInterface` / `ProblemDetailsExceptionInterface`); API-Controller/Listener mappen sie auf Problem Details
- [ ] Revisionskonflikt (`OptimisticLockException`) bleibt Doctrine-Exception, Web fängt sie direkt
- [ ] Referenz-/Feldfehler laufen weiter als `ValidationFailedException` mit Pfaden (`versionId`, `farbeId`, `eigenschaftswerte[n].wert`); Web mappt Pfade auf Formularfelder
- [ ] `EigenschaftPflege`, `ModellPflege`, `VersionPflege` bleiben unverändert (nicht Teil dieser Story)
- [ ] API-Verhalten unverändert; bestehende API-Tests grün

**Security**
- [ ] Neue Firewall `admin` (Pfad `^/admin`), VOR `main`, Session, Provider `admin`, `user_checker` `App\Security\AdminChecker`
- [ ] `form_login` (Login-Seite `/admin/login`), `logout` (`/admin/logout`), CSRF, `login_throttling` 5 / 15 min wie API; kein `remember_me`
- [ ] Firewall-Pattern `^/admin(/|$)`; kollidiert nicht mit `^/api/v1/admin` (Anker `^`); Reihenfolge: `dev`, API-Firewalls, `admin`, `main`
- [ ] `when@test`: `login_throttling.cache_pool: app.test.rate_limiter_storage` auch für `admin` (wie `api_login`)
- [ ] Login/Logout-CSRF über stateless Token-IDs `authenticate`, `logout` (Flex-Standard aus E2-F1 prüfen, ggf. ergänzen)
- [ ] `access_control`: `^/admin/login` `PUBLIC_ACCESS`, übrige `^/admin` `IS_AUTHENTICATED_FULLY`; keine Rollen; Regeln vor `^/api`-Regel unkritisch (andere Pfade)
- [ ] Nach Login Redirect `/admin/waren`; Logout Redirect `/admin/login`

**Seiten** (Web-Controller rufen `WarePflege` und Lese-Services direkt, kein HTTP-Umweg)
- [ ] `GET/POST /admin/login`: Formular E-Mail/Benutzername + Passwort, Fehlermeldung deutsch, Drosselung-Hinweis
- [ ] `GET /admin/waren`: Tabelle (Bootstrap), Pagination, Spalten Hersteller/Modell/Version, Farbe, Zustand, Preis, Status (verkauft / gesperrt / gelöscht); Daten via `WareRepository::findeSeite` (Sortierung fix `eingestelltAm` absteigend)
- [ ] Standard: nicht gelöschte Waren (`geloescht = false`). Schalter „Nur gelöschte anzeigen“ (`?geloescht=1`): zeigt ausschließlich gelöschte (Semantik von `findeSeite`)
- [ ] Bearbeiten/Löschen einer gelöschten Ware → 404; Zeilen gelöschter Waren ohne Aktionen
- [ ] Zeile verkaufter Ware: Bearbeiten/Löschen nicht angeboten
- [ ] `GET/POST /admin/waren/neu`: Formular `WareType`
- [ ] `GET/POST /admin/waren/{id}/bearbeiten`: Formular `WareType`, `revision` hidden
- [ ] `POST /admin/waren/{id}/loeschen`: CSRF-Token, Bestätigungsdialog (Bootstrap-Modal)
- [ ] `WareType`: Version (Auswahl), Farbe, Zustand (Enum, 5 Stufen), Preis in EUR (`MoneyType`, divisor 100 → Cent), Beschreibung, Eigenschaftswerte je Warentyp (z. B. Speicher in GB, Pflicht bei Smartphone)
- [ ] Eigenschaften je Warentyp: Version zuerst wählen (Seite lädt per GET `?version=<id>` neu, Turbo), danach Eigenschaftsfelder; bei Bearbeiten Version fix (nur Web-Entscheidung; `WarePflege::aendern` erlaubt Versionswechsel per `versionId`, die API bleibt unverändert). Umsetzung: Feld `disabled`/nicht gemappt, Controller setzt `WareEingabe::versionId` auf aktuelle Version der Ware (disabled-Felder werden nicht übertragen); Eigenschaftswerte immer vollständig mitsenden (`ersetzeEigenschaftswerte`)
- [ ] Validierung: Fehler am Feld, Response 422 (Turbo)
- [ ] Konflikte als Flash/Formularfehler deutsch: gesperrt (Preisänderung/Löschen), verkauft (nicht änderbar), Revisionskonflikt (Hinweis „Ware wurde zwischenzeitlich geändert“, Formular neu laden)
- [ ] Stammdatenpflege (Hersteller, Modell, Version, Farbe, Eigenschaften) nicht enthalten; weiter über Admin-API

### C. Shop (öffentlich)
- [ ] `GET /`: Warenliste, ersetzt Platzhalter; `WareRepository::findeKatalogSeite` (nur unverkaufte, nicht gelöschte Waren, E1-F6; kein eigener Katalog-Service vorhanden); gesperrte (`Ware::isGesperrt`) mit Hinweis „reserviert“
- [ ] Sortierung `WarenSortierung`, Pagination; keine weiteren Filter
- [ ] `GET /waren/{id}`: Detail (Hersteller, Modell, Version, Farbe, Zustand, Eigenschaftswerte, Beschreibung, Preis); unbekannt/verkauft/gelöscht → 404. Abweichung zur API: `GET /api/v1/waren/{id}` liefert verkaufte Ware (200); Web prüft `isVerkauft()` selbst (`findAktivMitDetails` + Prüfung)
- [ ] „In den Warenkorb“: `POST /warenkorb/hinzufuegen/{id}` mit CSRF; `SessionWarenkorb::hinzufuegen`
- [ ] Antwort Turbo Stream: Badge aktualisieren + Flash; ohne Turbo Redirect mit Flash
- [ ] Flash-Fälle: Erfolg, schon im Warenkorb, nicht verfügbar (`WareNichtGefunden`/verkauft), Warenkorb voll (50, `WarenkorbVoll`)
- [ ] Nutzung nur über Firewall `main` (Session); `/api` bleibt stateless

### D. Warenkorb-Seite
- [ ] `GET /warenkorb`: `SessionWarenkorb::anzeigen()`; Positionen mit Kurzinfo (Hersteller/Modell/Version/Farbe/Zustand), Preis-Snapshot, Hinweis bei Preisabweichung (aktueller Preis), Hinweis gesperrt/nicht verfügbar, Summe
- [ ] Leerer Warenkorb: Hinweis + Link zum Shop
- [ ] Entfernen: `POST /warenkorb/entfernen/{id}` mit CSRF, Turbo Stream (Zeile, Summe, Badge)
- [ ] Leeren: `POST /warenkorb/leeren` mit CSRF
- [ ] Tauschen: Button „Variante tauschen“ je Position; Turbo-Frame zeigt Alternativen derselben Version (`WareRepository::findeKatalogSeite` mit Filter `version` wie `GET /api/v1/waren?version=<id>`; Pagination beachten; aktuelle Ware und bereits im Warenkorb liegende ausgeblendet; gesperrte mit „reserviert“ weiter wählbar) mit Farbe, Speicher (Eigenschaftswert), Zustand, Preis
- [ ] Auswahl tauscht: `POST /warenkorb/tauschen/{alt}/{neu}` mit CSRF; erst `hinzufuegen(neu)`, dann `entfernen(alt)`; schlägt Hinzufügen fehl, bleibt alte Position, Flash mit Grund
- [ ] Voller Warenkorb (50): Hinzufügen scheitert, Hinweis „Warenkorb voll“ erklärt das
- [ ] Prüfung „gleiche Version“ nur im Frontend (Abgleich Version der Position und der neuen Ware im Controller)
- [ ] Getauschte Position: neue ID, neuer Preis-Snapshot, am Ende der Liste
- [ ] Kein „Zur Kasse“, keine Bestellung, kein Customer-Login

### E. Tests (je Abschnitt A–D zusammen mit der Umsetzung, Red/Green)
- [ ] A: Preisfilter (Unit: 0, 1.234,56, 100 → „1,00 €“); Layout rendert Navbar, Flash, Badge-ID; Badge zeigt Anzahl Positionen
- [ ] B: Login ok / falsch / Throttling (6. Versuch gedrosselt), Logout
- [ ] B: `/admin/waren` ohne Login → Redirect `/admin/login`
- [ ] B: Liste (Standard ohne gelöschte, `?geloescht=1` nur gelöschte), Anlegen (inkl. Eigenschaftswert Pflicht bei Smartphone), Bearbeiten (Version bleibt), Löschen mit CSRF; Löschen ohne gültiges Token abgelehnt
- [ ] B: gesperrte Ware Preisänderung/Löschen abgelehnt, verkaufte Ware nicht änderbar, Revisionskonflikt, gelöschte Ware bearbeiten → 404
- [ ] B: Customer-Session und JWT geben keinen Zugriff auf `/admin`; `/api/v1/admin/*` ohne JWT weiter `401`
- [ ] B: Entkopplung: bestehende API-Tests für Waren-Pflege grün, `WarePflege`/`Referenzen` ohne `App\Api`-Abhängigkeit (Architekturtest per Reflection/Quelltext-Prüfung oder PHPStan)
- [ ] C: Liste und Detail öffentlich, verkaufte/gelöschte fehlen, Detail verkauft/gelöscht/unbekannt 404, gesperrte mit „reserviert“
- [ ] C: Hinzufügen mit/ohne CSRF, doppelt, nicht verfügbar, Warenkorb voll; Badge aktualisiert (Turbo Stream und Redirect-Fallback)
- [ ] D: Seite, Entfernen, Leeren, Preisabweichung, gesperrte/verkaufte Ware, leerer Warenkorb
- [ ] D: Tauschen ok (neue Position am Ende, alte weg), Alternativen nur gleiche Version, Warenkorb voll → alte bleibt, neue Ware verkauft → alte bleibt, fremde Version abgelehnt, ohne CSRF abgelehnt
- [ ] Gesamt: `/api` setzt weiter kein Session-Cookie, `/api` mit Web-Session ohne JWT → `401`
- [ ] Gesamt: bestehende Tests grün

## Akzeptanzkriterien
- `/admin/login` erreichbar; richtige Zugangsdaten → Redirect `/admin/waren`; falsche → Fehlermeldung deutsch.
- `/admin/*` (außer Login) ohne Login → Redirect `/admin/login`.
- Nach 5 Fehlversuchen in 15 min Login gedrosselt.
- Admin kann Ware anlegen, bearbeiten, löschen (Soft-Delete); Löschen nur per POST mit gültigem CSRF-Token.
- Gesperrte Ware: Preisänderung und Löschen abgelehnt, deutsche Meldung. Verkaufte Ware: nicht änderbar. Revisionskonflikt: Meldung, keine Überschreibung.
- Admin-Liste zeigt Status verkauft/gesperrt, blendet gelöschte standardmäßig aus, Schalter zeigt nur gelöschte, paginiert.
- `/api/v1/admin/*` bleibt von Firewall `admin` unberührt (JWT, stateless).
- `WarePflege` hängt nicht von `App\Api` ab; API-Verhalten und API-Tests unverändert.
- Keine Rollen, keine `role_hierarchy`; Firewall `admin` vor `main`.
- `/` zeigt Warenliste ohne Login; verkaufte und gelöschte Waren fehlen.
- Gast kann Ware in den Warenkorb legen; Badge zeigt Anzahl; Fehlerfälle zeigen Flash.
- `/warenkorb` zeigt Positionen, Summe, Preisabweichung, Hinweis gesperrt/nicht verfügbar; Entfernen und Leeren funktionieren (CSRF).
- Tauschen: Alternativen nur derselben Version; Erfolg ersetzt Position; Fehler lässt alte Position bestehen.
- Beträge als „1.234,56 €“; Texte deutsch; kein jQuery, kein neues Paket.
- Kein „Zur Kasse“, kein Customer-Login.
- `/api` stateless, kein Session-Cookie.
- `composer test`, `composer stan`, `composer cs`, `lint:container`, `lint:twig`: grün.

## Entscheidungen
- Zuschnitt? → Alle Webseiten in einer Story E2-F2, Installation getrennt in E2-F1 (User)
- Entkopplung `WarePflege`? → neutrales `WareEingabe`; API-`WareRequest` und Web-Form bilden darauf ab. Verworfen: Form direkt auf `WareRequest` (Kopplung Web an API)
- Web-Controller? → rufen Services direkt, kein HTTP-Umweg über eigene API
- Admin-Firewall? → eigene `admin`, Session, Provider `admin` (Env), `AdminChecker`, Throttling 5 / 15 min, kein `remember_me`, keine Rollen
- Dynamische Eigenschaften? → Version zuerst wählen, Seite lädt neu; Version bei Bearbeiten fix
- Preis im Formular? → EUR per `MoneyType` (divisor 100), intern Cent
- Gelöschte Waren in Admin-Liste? → ausgeblendet; Schalter „Nur gelöschte anzeigen“ (Semantik `findeSeite`), gelöschte nicht bearbeitbar
- Version im Web beim Bearbeiten? → fix (reine Web-Entscheidung); `WarePflege::aendern` erlaubt Versionswechsel, API unverändert
- Shop-Detail verkaufte Ware? → 404 im Web (API `GET /api/v1/waren/{id}` liefert 200)
- Alternativen-Quelle beim Tauschen? → `WareRepository::findeKatalogSeite` (kein Katalog-Service vorhanden)
- Löschen? → POST + CSRF + Bootstrap-Modal
- Stammdatenpflege im Web? → nein, später; Admin nutzt Admin-API
- Preisformat? → Twig-Filter `preis` mit `number_format`, kein `symfony/intl`
- Shop-Detailseite? → ja (`/waren/{id}`)
- Shop-Filter? → keine; nur Sortierung und Pagination (minimal)
- Tauschen? → Frontend-Ablauf aus E1-F11: Alternativen über Katalog-Filter `version`, `hinzufuegen(neu)` dann `entfernen(alt)`; „gleiche Version“ nur im Frontend geprüft
- Customer-Web-Login, Registrierung, Bestellseiten? → nicht in dieser Story (Später, siehe `E2-F1-frontend-setup.md`)
- jQuery? → nein (siehe E2-F1)
- Bootstrap-Icons? → nein; Text-Buttons

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
ZIEL
Webseiten auf E2-F1: Layout, Admin-Login + Waren-CRUD, öffentlicher Shop, Gast-Warenkorb-Seite mit Tauschen.

VORAB / RISIKEN
- Abschnittsweise umsetzen: A Layout, B Admin, C Shop, D Warenkorb, jeweils mit Tests (E).
- B zuerst Entkopplung WarePflege (WareEingabe); API-Tests müssen unverändert grün bleiben.
- Firewall `admin` VOR `main`; `main` bleibt ohne Login. Keine Rollen.
- Tauschen: Alternativen über `WareRepository::findeKatalogSeite` (Filter version); Ablauf siehe E1-F11 „Hinweise für das Frontend“.
- Detail verkaufter Ware: Web 404, API 200 (bewusst).
- Admin-Liste: `findeSeite(geloescht)` zeigt NUR gelöschte bei true.

VORGABEN
- Symfony-Standard bevorzugen (Form, CSRF, Security, Turbo Streams); kein jQuery, kein neues Paket, kein symfony/translation.
- Web-Controller dünn, Logik in vorhandenen Services.

ABLAUF
Skill `feature-umsetzen`.
```
