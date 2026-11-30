---
id: E1-F15
titel: Warenkorb-API REST-konform (Liste bei GET, ID bei DELETE)
epic: E1
status: mergerequest
voraussetzungen:
  - E1-F8
  - E1-F12
---

# E1-F15: Warenkorb-API REST-konform (Liste bei GET, ID bei DELETE)

## User Story
Als API-Client-Entwickler will ich, dass die Customer-Warenkorb-API REST-Konventionen folgt (Collection liefert Liste, Löschen adressiert Ressource per ID). Nutzen: konsistente API, erweiterbar, auch wenn pro Customer nur ein Warenkorb existiert.

## Aufgaben

### 1. Ist-Zustand (E1-F8, `WarenkorbController` Customer)
- Präfix `/api/v1/me/warenkoerbe`
- `GET` → einzelnes Objekt (ohne `id`)
- `POST /positionen`, `DELETE /positionen/{id}`, `DELETE` (leeren, ohne ID)
- `Warenkorb`-Entity hat UUID (v7), `WarenkorbResponse` enthält sie nicht

### 2. Neue Routen (Präfix `/api/v1/me/warenkoerbe`, JWT, nur eigene Warenkörbe)
- [ ] `GET /` → Liste; Format wie Projekt-Listen: `items`, `page`, `limit`, `total`; keine Query-Parameter (`page` = 1, `limit` = 20 fest); höchstens 1 Eintrag; kein Warenkorb → `items: []`, `total: 0`, HTTP 200
- [ ] `GET /{id}` → Einzelansicht (`WarenkorbResponse`); fremde/unbekannte ID → 404
- [ ] `POST /` → Warenkorb anlegen (kein Body); neu → 201 + `Location` + Body `WarenkorbResponse`; existiert schon → 200 + vorhandener Warenkorb (idempotent)
- [ ] `POST /{id}/positionen` → Ware hinzufügen (Body `wareId`); neu → 201, vorhanden → 200; Fehler wie E1-F8 (404 Ware, 409, 422); fremde/unbekannte Warenkorb-ID → 404
- [ ] `DELETE /{id}/positionen/{positionId}` → Position entfernen, 204; fremde/unbekannte Warenkorb- oder Position-ID → 404
- [ ] `DELETE /{id}` → Warenkorb leeren, 204; Warenkorb bleibt bestehen (Verhalten aus E1-F8 unverändert); fremde/unbekannte ID → 404
- [ ] Alte Routen entfernt (`GET /` als Objekt, `POST /positionen`, `DELETE /positionen/{id}`, `DELETE /`); kein Alias, kein Deprecation-Pfad
- [ ] ID-Format `Requirement::UUID`; ungültige UUID → 404 (Routing)

### 3. Response
- [ ] `WarenkorbResponse` erhält Feld `id` (UUID, Serializer-Gruppe `WARENKORB`)
- [ ] `WarenkorbAnsicht`/Service liefert Warenkorb-ID
- [ ] Neue Listen-Response mit `items` (list `WarenkorbResponse`), `page`, `limit`, `total` (bestehende Listen-Basis aus E1-F5b/E1-F6 wiederverwenden)
- [ ] Zugriff auf fremde Warenkörbe: Prüfung `Warenkorb.customer === aktueller Customer` im Service; ohne Voter (wie E1-F8), Treffer → 404
- [ ] Service-Logik (Hinzufügen-Regeln, Limit 50, Summe) unverändert; Web/`SessionWarenkorb`/`Bestellung` nicht betroffen

### 4. OpenAPI
- [ ] `nelmio/api-doc-bundle`: neue Routen, `id`-Pfadparameter, Listen-Schema, Responses 401/404/409/422 je Route

### 5. Tests
- [ ] `tests/Functional/Api/V1/Customer/WarenkorbApiTest.php`: alle Routen neu (Liste leer/mit Eintrag, Einzelansicht, Anlegen 201/200, Hinzufügen, Entfernen, Leeren, fremde ID → 404, ohne JWT → 401)
- [ ] Weitere Treffer auf `warenkoerbe` anpassen: `tests/Functional/Api/ApiAccessTest.php`, `tests/Functional/Api/V1/Customer/BestellungApiTest.php`, `tests/Functional/Web/WebSessionApiTest.php`, `tests/Integration/Security/FirewallMapTest.php`
- [ ] Acceptance-Tests (Codeception): prüfen, ob Warenkorb-API genutzt; Treffer anpassen

### 6. Postman (E1-F12)
- [ ] `postman/agan.postman_collection.json`, Ordner Warenkorb: Requests/URLs/Skripte auf neue Routen; Collection-Variable `warenkorbId` (aus Anlegen/Liste gesetzt); `positionId` wie bisher
- [ ] Hinweis in `E1-F12-postman.md` nicht nötig (keine Pfade genannt); Collection bleibt per Test/Prüfung gültig

### 7. Backlog-Dateien aktualisieren
- [ ] `E1-F8-warenkorb.md`: Abschnitt 7 (Routen), Entscheidung „Routen“/„Warenkorb leeren“ → Verweis „ersetzt durch E1-F15“ (Status bleibt `finished`)
- [ ] `E1-F11-warenkorb-ware-tauschen.md` Zeile 38: Tausch-Pfade auf `POST /{id}/positionen` und `DELETE /{id}/positionen/{positionId}` (nur Pfade; Inhalt sonst unverändert)
- [ ] `E2-F3-shop.md` Zeile 67: Pfad `GET /api/v1/me/warenkoerbe` bleibt gültig (Erwartung 401); prüfen, nichts ändern wenn zutreffend
- [ ] Hinweis: PO-Assistent ändert `finished`-Dateien nur mit diesem Auftrag; Haupt-Agent beauftragt die Aktualisierung (Abschnitt 7) nach Umsetzung

### 8. Nicht umsetzen
- [ ] Mehrere Warenkörbe je Customer (Unique je Customer bleibt)
- [ ] Web-Frontend (`/warenkorb`-Routen): nutzt `CustomerWarenkorb`/`SessionWarenkorb`-Services, nicht die REST-API → keine Änderung
- [ ] Paginierungs-Parameter, Filter, Sortierung
- [ ] Löschen des Warenkorb-Datensatzes

## Akzeptanzkriterien
- `GET /api/v1/me/warenkoerbe` → 200, `items` (Liste), `page`, `limit`, `total`
- Ohne Warenkorb: `items: []`, `total: 0`
- Mit Warenkorb: genau 1 Eintrag mit `id`, `positionen`, `summe`, `anzahl`
- `GET /{id}` eigener Warenkorb → 200; fremde/unbekannte/ungültige ID → 404
- `POST /` neu → 201 + `Location`; erneut → 200, gleiche ID
- `POST /{id}/positionen` neu → 201, vorhanden → 200; verkauft → 409; unbekannte Ware → 404; 51. Position → 409; ungültige `wareId` → 422
- `DELETE /{id}/positionen/{positionId}` → 204; fremde Position/Warenkorb → 404
- `DELETE /{id}` → 204; Warenkorb danach leer, `GET /{id}` zeigt 0 Positionen
- Fremde Warenkorb-ID bei allen Routen mit ID → 404, keine Änderung am fremden Warenkorb
- Ohne gültiges Customer-JWT → 401 Problem Details
- Alte Routen liefern 404/405
- OpenAPI-Doku zeigt neue Routen
- Postman-Collection nutzt neue Routen, keine alten Pfade mehr
- Web-Seiten und Bestellung funktionieren unverändert (Tests grün)
- PHPUnit, Codeception, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- GET Collection → Liste im Projekt-Listenformat (`items`/`page`/`limit`/`total`), ohne Parameter (Empfehlung PO; Konsistenz E1-F5b/E1-F6)
- Zusätzlich `GET /{id}` → ja (Empfehlung PO; REST-Standard)
- Positions-Routen → unter `/{id}/positionen` (Empfehlung PO; Ressourcen-Hierarchie)
- Anlegen → neu `POST /` (idempotent), da `POST /{id}/positionen` bestehenden Warenkorb braucht; Service-Auto-Anlage für Web/Bestellung unverändert (Empfehlung PO)
- DELETE `/{id}` → leert Warenkorb, löscht ihn nicht (Verhalten aus E1-F8)
- Fremde/unbekannte Warenkorb-ID → 404 (wie Position-ID in E1-F8)
- Leere Liste, wenn kein Warenkorb → 200 `items: []`
- Alte Routen → ersatzlos entfernt (kein Alias)
- Web-Frontend → keine Änderung (nutzt Services, nicht REST-API)
- Postman-Variable `warenkorbId` → Environment-Variable, nicht Collection-Variable; `PostmanCollectionAbgleichTest` verbietet Collection-Variablen; `positionId`/`bestellungId` liegen ebenfalls im Environment

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

(keine)

## Developer-Prompt
```text
Ziel: Customer-Warenkorb-API auf REST-Routen umstellen (Abschnitte 2–3), alle Stellen (Tests, OpenAPI, Postman, Backlog-Verweise) anpassen.

Vorab:
- `WarenkorbAnsicht`/`CustomerWarenkorb` um Warenkorb-ID und Zugriff per ID + Customer erweitern; Auto-Anlage im Service für Web/Bestellung nicht ändern.
- Listen-Response: bestehende Basis aus E1-F5b/E1-F6 wiederverwenden, nicht neu erfinden.
- Alle Treffer auf `warenkoerbe` per Grep in `tests/`, `postman/`, `src/` prüfen (Abschnitt 5/6).
- Backlog-Dateien nicht selbst ändern (Abschnitt 7): Haupt-Agent beauftragt `po_assistent`.
- Postman-JSON nach Änderung auf Gültigkeit prüfen.

Ablauf: Skill `feature-umsetzen`.
```
