---
id: E1-F16a
titel: Namenskonzept und Mapping Deutsch → Englisch
epic: E1
status: mergerequest
voraussetzungen:
  - E1-F15
  - E2-F5c
---

# E1-F16a: Namenskonzept und Mapping Deutsch → Englisch

## User Story
Als Entwickler will ich ein verbindliches Mapping deutscher Domänenbegriffe auf englische Namen. Nutzen: Umbenennung in F16b–d einheitlich, Namen fachlich sinnvoll.

## Aufgaben
### 1. Namenskriterien
- [ ] Kriterien in `glossar.md` festhalten (Vorschlag siehe Entscheidungen)
### 2. Mapping
- [ ] Startvorschlag (Entscheidungen) gegen `src/`, `tests/`, `templates/`, `config/`, `assets/` prüfen (Grep deutscher Bezeichner)
- [ ] Fehlende Begriffe ergänzen (u. a. `Entscheidung`, `Ablehnung`, `Ablehnungsgrund`, `Hinzufuegenergebnis`, `Uebernahme*`, `Loeschbar*`, `AktivFindbar`, `Sperrgrund`, `SperrRegel`, `Bestellstatus`, `Bestelleingabe`, `StammdatenPflege`, `Ansicht`, `Katalog`, `Pflege`)
- [ ] Jeden Eintrag auf Aussagekraft prüfen; Abweichung von wörtlicher Übersetzung begründen
- [ ] Kollisionen mit PHP/Symfony/Doctrine/SQL prüfen, Alternativname notieren
- [ ] Mapping als Tabelle in `glossar.md` (neuer Abschnitt)
### 3. Freigabe
- [ ] Mapping dem User zur Freigabe vorlegen, erst danach F16b starten

## Akzeptanzkriterien
- `glossar.md` enthält Namenskriterien und vollständige Mapping-Tabelle (Deutsch, Englisch, Begründung bei Abweichung)
- Jeder deutsche Bezeichner-Stamm aus dem Code ist im Mapping
- Keine Kollision mit PHP-Reservewort, SQL-Reservewort, `\Attribute`, Doctrine-/Symfony-Klassen
- User hat Mapping freigegeben
- Kein Code geändert

## Entscheidungen
- Kriterien → (1) Domänenbegriff aus Mapping, (2) keine wörtliche Übersetzung bei Missverständnis, (3) kein SQL-/PHP-Reservewort, (4) Rolle statt Technik (kein `Manager`/`Helper`/`Data`), (5) Klassen = Substantive, Methoden = Verben, Enum-Fälle englisch
- Startvorschlag Mapping → Warenkorb `Cart`, Warenkorbposition `CartItem`, Ware `Article`, Bestellung `Order` (Tabelle `orders`), Bestellposition `OrderItem`, Hersteller `Manufacturer`, Warentyp `ProductType`, Modell `Model`, Version `ModelVersion` (Kollision Doctrine-Migrations-`Version*`), Farbe `Color`, Zustand `Condition`, Stammdatum `ReferenceData`, Eigenschaft `ProductAttribute`, Eigenschaftswert `ProductAttributeValue` (Kollision `\Attribute`), Sperre `Reservation`, Übernahme `Takeover` (Prüfung auf bessere Bezeichnung, z. B. `CartMerge`)
- Schlechte Namen neu benennen → `Entscheidung`, `Ablehnung`, `Loeschbar`, `Uebernahme` nicht wörtlich übersetzen, Rolle im Code prüfen
- Glossar-Änderung durch Developer, `glossar.md` bleibt deutsch

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

keine

## Developer-Prompt
```text
Ziel: Namenskonzept + Mapping in glossar.md (nur Doku, kein Code).
Vorab: Mapping-Startvorschlag in Entscheidungen ist nicht final; alle deutschen Bezeichner per Grep erfassen und bewerten.
Vorgabe: Mapping dem User zur Freigabe zeigen, bevor F16b startet. Glossar bleibt deutsch.
Ablauf: Skill feature-umsetzen.
```
