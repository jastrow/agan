---
id: E1-F3
titel: Customer – Härtung und offene Entscheidungen aus E1-F2
epic: E1
status: Offen
voraussetzungen:
  - E1-F2
---

# E1-F3: Customer – Härtung und offene Entscheidungen aus E1-F2

## User Story
Als Product Owner will ich die offenen Sicherheits-, Betriebs- und Architekturentscheidungen aus E1-F2 klären und umsetzen. Nutzen: gehärtetes Customer-Backend vor Start von Epic 2.

## Aufgaben
> Konkrete Aufgaben folgen nach Beantwortung der offenen Fragen.

### 1. Entscheidungen klären
- [ ] Alle Punkte unter `## Offene Fragen` entscheiden
- [ ] Entscheidung je Punkt nach `## Entscheidungen` übernehmen
- [ ] Aufgaben und Akzeptanzkriterien je Entscheidung ableiten

## Akzeptanzkriterien
- Folgen nach Klärung der offenen Fragen

## Entscheidungen
- Herkunft → Punkte aus `E1-F2-customer.md`, ehemals Abschnitt „Offene User-/PO-Entscheidungen“; nicht blockierend für E1-F2
- Nicht Umfang → „Offene Minor-Befunde“ aus E1-F2 (eigene Aufräum-Story)

## Offene Fragen
> Antworten direkt unter die Frage schreiben.

- **Rate Limit `currentPassword`:** Fehlversuche bei `PUT /api/v1/me/password` und `DELETE /api/v1/me` begrenzen? (Optionen: A: ja, 5 / 15 min je Customer, Überschreitung HTTP 429 Problem Details / B: anderer Wert, bitte nennen / C: nein, Restrisiko akzeptiert)
- **`symfony/lock`:** Rate Limiter atomar machen (Race Conditions bei parallelen Anfragen). Komponente nicht im Tech-Stack. (Optionen: A: `symfony/lock` in Tech-Stack aufnehmen / B: nicht aufnehmen, Restrisiko akzeptiert)
- **`symfony/messenger`:** Mailversand asynchron; beseitigt Timing-Enumeration bei Resend / Reset-Anforderung. Komponente nicht im Tech-Stack. (Optionen: A: `symfony/messenger` aufnehmen, Transport bitte nennen (z. B. Doctrine) / B: nicht aufnehmen, Restrisiko akzeptiert)
- **Deployment `trusted_proxies` / `trusted_hosts`:** Wichtig für Client-IP (IP-Rate-Limits) und Host-Header in Mail-Links. (Optionen: A: Werte per `.env` konfigurierbar, Standard leer, Doku im Backlog / B: konkrete Zielumgebung (Proxy / Load Balancer) nennen, Werte festlegen / C: nicht jetzt, erst bei Deployment-Feature)
- **Timing beim Login:** Antwortzeit unterscheidet unbekannte E-Mail von bekannter E-Mail (Passwort-Hash-Prüfung entfällt). (Optionen: A: Dummy-Hash-Prüfung bei unbekannter E-Mail umsetzen / B: Restrisiko akzeptieren)
- **Passwortregel:** Aktuell min. 12 Zeichen + `PasswordStrength` medium; reines ASCII-Passwort braucht praktisch ≥ 13 Zeichen. (Optionen: A: so lassen / B: Strength-Stufe senken auf weak, Länge 12 bleibt / C: Strength entfernen, nur Mindestlänge (z. B. 12) / D: andere Regel, bitte nennen)
- **Architektur-Entkopplung:** `App\Customer` von `App\Api` entkoppeln (eigene Eingabeobjekte, Domänen-Exceptions statt API-DTOs / HTTP-Exceptions) vor Epic 2, damit Web-Controller dieselben Application-Services nutzen. (Optionen: A: in E1-F3 umsetzen, vor Epic 2 / B: eigene Story, vor Epic 2 / C: später, erst bei Bedarf in Epic 2)
