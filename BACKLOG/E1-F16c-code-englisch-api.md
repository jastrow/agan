---
id: E1-F16c
titel: API-Pfade, JSON-Felder, OpenAPI und Postman ins Englische
epic: E1
status: promptready
voraussetzungen:
  - E1-F16b
  - E1-F12
---

# E1-F16c: API-Pfade, JSON-Felder, OpenAPI und Postman ins Englische

## User Story
Als API-Nutzer will ich englische Pfade und JSON-Felder. Nutzen: konsistente öffentliche Schnittstelle.

## Aufgaben
### 1. API
- [ ] Pfade unter `/api/v1` nach Mapping umbenennen (z. B. `/waren`, `/warenkoerbe`, `/positionen`)
- [ ] JSON-Felder und Query-Parameter umbenennen (z. B. `wareId`)
- [ ] Übergangsmittel aus F16b (`#[SerializedName]` o. ä.) entfernen
- [ ] Problem-Details-`type`-Werte englisch; `title`/`detail` bleiben deutsch
### 2. Doku
- [ ] OpenAPI-Attribute/Beschreibungen angleichen (Texte deutsch oder englisch wie bisher, Bezeichner englisch)
- [ ] Postman-Collection (E1-F12) anpassen
### 3. Absicherung
- [ ] Kein Verhalten ändern; Tests nur um Namen anpassen

## Akzeptanzkriterien
- Kein deutscher Pfad, kein deutsches JSON-Feld, kein deutscher Query-Parameter unter `/api/v1`
- OpenAPI-Doku und Postman-Collection passen zu Pfaden/Feldern
- Problem-Details-`type`-Werte englisch
- `composer test`, `composer stan`, `composer cs` grün

## Entscheidungen
- Breaking Change unter `/api/v1` akzeptiert (keine Produktiv-Clients)

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: öffentliche API englisch, Doku und Postman angleichen.
Vorab: Web-Frontend (Twig/JS) ruft ggf. API-Pfade auf; Verweise mitziehen.
Vorgabe: Ändere nur Namen; Verhalten gleich.
Ablauf: Skill feature-umsetzen.
```
