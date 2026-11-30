---
id: E1-F11
titel: Warenkorb – Variante tauschen (Katalog-Filter Version)
epic: E1
status: finished
voraussetzungen:
  - E1-F6
  - E1-F8
  - E1-F9
---

# E1-F11: Warenkorb – Variante tauschen (Katalog-Filter Version)

## User Story
Als Käufer (angemeldeter Customer oder Gast) will ich im Warenkorb eine Ware gegen eine andere Variante derselben Version tauschen (z. B. iPhone 13 pro: andere Farbe, anderer Speicher, anderer Zustand). Nutzen: Auswahl anpassen, ohne neu zu suchen.

## Aufgaben
### 1. Umfang und Abgrenzung
- [ ] Backend-Umfang: nur Katalog-Filter `version` an `GET /api/v1/waren`
- [ ] Kein Tausch-Endpunkt, kein Varianten-Endpunkt, kein `versionId` an der Warenkorbposition
- [ ] Kein `SessionWarenkorb::tauschen`, keine `TauschenRegel`, keine neuen Exceptions
- [ ] Keine Änderung an `Ware`, kein neues Entity, keine Migration
- [ ] Tauschen = Frontend-Ablauf mit bestehenden Endpunkten (E1-F8), siehe „Hinweise für das Frontend“
- [ ] Kein neues Editieren im Backend; „Editieren verworfen“ (E1-F8) bleibt gültig

### 2. Katalog-Filter `version`
- [ ] Query-Parameter `version` (UUID) an `GET /api/v1/waren`, analog Filter `modell`
- [ ] Anpassung: `src/Api/V1/Request/Katalog/WarenKatalogQuery.php`, `src/Controller/Api/V1/Katalog/WareController.php`, `WareRepository::findeKatalogSeite`
- [ ] Ungültige UUID → 422 (wie bei anderen Filtern)
- [ ] Kombinierbar mit den anderen Filtern, Sortierung und Pagination
- [ ] Katalog liefert weiter nur unverkaufte, nicht gelöschte Waren; gesperrte Waren mit `locked`
- [ ] OpenAPI-Parameter `version` ergänzen
- [ ] Funktionstests (siehe Akzeptanzkriterien)

### 3. Hinweise für das Frontend (Epic 2, Twig/Turbo; keine Backend-Aufgabe)
- [ ] Version der Position: `version` (Referenz mit ID) in `WarenkorbWareResponse`
- [ ] Varianten: `GET /api/v1/waren?version=<id>` (Pagination beachten)
- [ ] Tauschen Customer: zuerst `POST /api/v1/me/warenkoerbe/{id}/positionen` (neue Ware), dann `DELETE /api/v1/me/warenkoerbe/{id}/positionen/{positionId}` (alte Position)
- [ ] Tauschen Gast: `SessionWarenkorb::hinzufuegen`, dann `SessionWarenkorb::entfernen`
- [ ] Erst hinzufügen, dann löschen: scheitert Hinzufügen (verkauft, bereits im Warenkorb), bleibt alte Position erhalten
- [ ] Voller Warenkorb (50): Hinzufügen scheitert am Limit; Frontend erklärt das (Randfall, bewusst hingenommen)
- [ ] Getauschte Position: neue ID, neuer Preis-Snapshot, am Ende der Liste
- [ ] Prüfung „gleiche Version“ nur im Frontend; sicherheitlich unkritisch, jede Ware darf ohnehin in den Warenkorb
- [ ] Kein atomarer Tausch: kurz liegen beide Waren im Warenkorb; unkritisch, Sperre erst bei Bestellung (E1-F9)

## Akzeptanzkriterien
- `GET /api/v1/waren?version=<id>` liefert nur Waren dieser `Version`
- Verkaufte und soft-gelöschte Waren fehlen
- Gesperrte Ware erscheint mit `locked` = true
- Ungültige UUID → 422 Problem Details
- `version` kombiniert mit `modell` funktioniert (Schnittmenge)
- Kombination mit Sortierung und Pagination funktioniert
- Unbekannte, aber gültige UUID → leere Seite, 200
- OpenAPI enthält Parameter `version`
- Keine Migration, keine Änderung an Warenkorb-Endpunkten
- Funktionstests für alle Punkte oben
- PHPUnit, PHPStan (Level 8), PHPCS (PSR-12) grün

## Entscheidungen
- Tauschen im Backend (eigener Endpunkt, Service, Regel) → entfällt; Frontend tauscht mit POST + DELETE aus E1-F8 (User 2026-11-29)
- 1 Varianten-Endpunkt → entfällt; Katalog-Filter `version` an `GET /waren` (Option B, User 2026-11-29)
- 2 Aggregierte Optionen → entfallen; Frontend leitet Auswahl aus Katalog-Liste ab (User 2026-11-29)
- 3 Gesperrte Waren in der Liste → angezeigt mit `locked`, wie Katalog (User 2026-11-29)
- 4 Neue Ware schon im Warenkorb → entfällt im Backend; Hinzufügen scheitert wie in E1-F8, alte Position bleibt (User 2026-11-29)
- 5 Position-ID, Zeitpunkt, Reihenfolge → entfällt; neue Position mit neuer ID, neuem Snapshot, am Ende (User 2026-11-29)
- 6 Laufende eigene Bestellung → entfällt; Verhalten von DELETE aus E1-F8/E1-F9 unverändert (User 2026-11-29)
- 7 Tauschgrenze → Prüfung „gleiche Version“ nur im Frontend (User 2026-11-29)
- 8 HTTP-Methode → entfällt; kein neuer Endpunkt (User 2026-11-29)
- 9 Nicht verfügbare Alt-Position → entfällt; Frontend fügt neue Ware hinzu und löscht alte Position per DELETE (User 2026-11-29)
- Wording → „Bearbeiten“ im Warenkorb heißt „Variante tauschen“; keine Menge (Einzelstücke) (User-Rohtext)
- Speicher = `Eigenschaftswert` (Eigenschaft Speicher), nicht eigenes Feld (aus E1-F5a)
- Gast-Tauschen → Service `SessionWarenkorb::hinzufuegen`/`entfernen`; keine Gast-API-Routen (aus E1-F8)
- Revision E1-F8 → kein Widerspruch, da kein neues Editieren im Backend (PO-Einordnung)

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

## Developer-Prompt
```text
Ziel: Katalog-Filter `version` (UUID) an GET /api/v1/waren, analog zum vorhandenen Filter `modell`.
Vorgaben:
- Nur Filter, OpenAPI-Parameter, Funktionstests. Kein Tausch-Endpunkt, keine Warenkorb-Änderung, keine Migration.
- Orientierung am Filter `modell`: WarenKatalogQuery, WareController, WareRepository::findeKatalogSeite.
- Abschnitt „Hinweise für das Frontend“ ist nur Kontext, nicht umsetzen.
Ablauf: Skill feature-umsetzen.
```
