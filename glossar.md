# Glossar

| Begriff | Bedeutung |
|---|---|
| Health-Endpoint | `GET /api/v1/health`. Öffentlicher Status-Check ohne JWT, inkl. DB-Verbindung. DB ok → HTTP `200`, `{"status":"ok","database":"ok"}`. DB nicht erreichbar → HTTP `503`, `{"status":"error","database":"error"}`. Quelle: `BACKLOG/E1-F1-techstack-setup.md`. |
| Customer | Registrierter Endkunde mit Konto. Entity `Customer`. Keine Rollen: Zugriff = als Customer angemeldet. Pflichtfelder: E-Mail, Passwort, Anrede, Vorname, Nachname, Geburtstag. Quelle: `BACKLOG/E1-F2-customer.md`. Englischer Code-Name: `Customer`, Felder `salutation`, `firstName`, `lastName`, `birthday` (bereits englisch; Anrede-Werte siehe Namenskonzept). |
| Bestätigter Account | Customer hat E-Mail über Bestätigungslink (24 h gültig) bestätigt. Voraussetzung für Login und Passwort-Reset. Quelle: `BACKLOG/E1-F2-customer.md`. |
| Soft Delete / gelöschter Account | Customer per Löschzeitpunkt als gelöscht markiert. Datensatz und E-Mail bleiben, kein physisches Löschen. Login, Reset und Bestätigung nicht möglich. Englischer Code-Name: `deletedAt`, `isDeleted()`, `markDeleted()`; als Interface für Artikel und Stammdaten `SoftDeletable` (vorher `Loeschbar`). Quelle: `BACKLOG/E1-F2-customer.md`. |
| Reaktivierung | Neuregistrierung mit E-Mail eines gelöschten Accounts. Gleicher Datensatz (gleiche ID), alle Daten inkl. Passwort überschrieben, Löschzeitpunkt entfernt, Account unbestätigt, neue Bestätigungs-E-Mail. Quelle: `BACKLOG/E1-F2-customer.md`. |
| Problem Details | Fehlerformat aller API-Fehler: `application/problem+json` nach RFC 9457. Felder `type` (stabil), `title`, `status`; Feldfehler in `violations`. Quelle: `BACKLOG/E1-F2-customer.md`. |
| Ausstehende E-Mail | Neue E-Mail nach Änderung per `PATCH /api/v1/me`, gemerkt bis zur Bestätigung. Alte E-Mail bleibt bis dahin gültig, Login bleibt aktiv. Bestätigung über denselben Link/dieselbe Route wie bei der Registrierung → neue E-Mail überschreibt alte. Quelle: `BACKLOG/E1-F2-customer.md`. |

## Namenskonzept Englisch (E1-F16a)

Verbindliche Grundlage für die Umbenennung in `E1-F16b` (PHP/DB), `E1-F16c` (API) und `E1-F16d` (Frontend). Dieses Glossar, Backlog, `CLAUDE.md`, Rules, Skills und Commit-Messages bleiben deutsch. Endnutzer-Texte (UI, Mails, Validierungsmeldungen, Problem-Details-`title`/`detail`) bleiben deutsch; Translation-Keys gibt es nicht (Texte stehen direkt in Twig, E2-F1; `symfony/translation` ist nicht im Tech-Stack). Status: vom User freigegeben am 2026-12-02 (`E1-F16a`).

### Namenskriterien

1. **Domänenbegriff aus dem Mapping.** Ein Fachbegriff heißt überall gleich (Klasse, Methode, Property, Spalte, JSON-Feld, Route, Template). Kein zweiter Name für dasselbe Ding.
2. **Keine wörtliche Übersetzung bei Missverständnis.** Der englische Name beschreibt die Rolle im Code, nicht das deutsche Wort (z. B. `Uebernahme` ist ein Zusammenführen → `CartMerge`, nicht `Takeover`; `Entscheidung` ist ein Prüfurteil → `AddToCartVerdict`).
3. **Kein Reservewort.** Weder PHP- noch PostgreSQL-Reservewort als Bezeichner, Tabellen- oder Spaltenname (Ausnahme `orders`: Tabelle mit Plural, siehe Kollisionsprüfung). Keine Namensgleichheit mit `\Attribute`, Doctrine-/Symfony-/Nelmio-Klassen, die im selben Kontext importiert werden.
4. **Rolle statt Technik.** Kein `Manager`, `Helper`, `Data`, `Util`, `Handler` ohne Fachbezug. Services nach Rolle (`CartMerger`, `OrderStarter`), analog zu den vorhandenen `PasswordChanger`, `AccountDeleter`.
5. **Wortart.** Klassen, Interfaces, Enums = Substantive; Methoden = Verben (`add`, `cancel`, `findActive`); Booleans mit `is`/`has`; Enum-Fälle englisch (PascalCase), Enum-Werte englisch `snake_case`.

Querschnittsregeln:
- Schreibweise US-englisch (`canceled`, `color`).
- DB: Tabellen und Spalten `snake_case`, Tabellen im Singular; Ausnahme `orders` (`order` ist SQL-Reservewort).
- Zeitstempel: `…At` / `…_at` (`createdAt`, `deletedAt`, `soldAt`); angepasst an `Customer` (`deletedAt`, `markDeleted()`).
- URL-Segmente (Web und API): kebab-case, Ressourcen im Plural des Klassennamens (`product-types`).
- Test-Klassen folgen dem Klassennamen (`CartMergerTest`). Test-Methoden (rund 1100, deutsche Sätze) werden in F16b als englische Sätze neu formuliert und aus den Wortstämmen unten abgeleitet; sie stehen nicht einzeln im Mapping.
- Namespace-Verzeichnisse folgen den Klassen (siehe Tabelle „Namespaces“).
- `Item` nur in `CartItem`, `OrderItem` (und Ableitungen wie `CartItemView`) sowie beim Interface `MasterDataItem`; sonst kein `Item` (der Artikel heißt `Article`, siehe Domänenbegriffe).
- „Account“ = Konto des Customers (`AccountDeleter`, `/account`); Zugangsdaten/Demo-Logins heißen `Access` (`DemoAccess`, `DemoAccessList`).
- Referenzfeld (JSON/Property mit `{id,name}`-Verweis) = Query-/`…Id`-Feld ohne `Id` (`productTypeId` → `productType`, siehe „Felder, Spalten, JSON“).
- Testsupport, Test-Hilfsklassen und Factories folgen den Wortstämmen und Mapping-Zeilen (Abschnitt „Testsupport und Methoden-Reste“); Factories = Entity-Name + `Factory`.

### Namespaces und Verzeichnisse

| Deutsch | Englisch | Art/Fundstelle | Begründung bei Abweichung |
|---|---|---|---|
| `App\Ware` | `App\Article` | Namespace `src/Ware` | Folgt `Ware` → `Article` |
| `App\Ware\Pflege` | `App\Article\Maintenance` | Namespace `src/Ware/Pflege` | „Pflege“ = Datenpflege durch Admin (anlegen, ändern, löschen) → `Maintenance`, nicht „Care“ |
| `App\Warenkorb` | `App\Cart` | Namespace `src/Warenkorb` | |
| `App\Warenkorb\Ansicht` | `App\Cart\View` | Namespace | „Ansicht“ = aufbereitete Darstellungsdaten → `View` (kein Twig-Bezug) |
| `App\Bestellung` | `App\Order` | Namespace `src/Bestellung` | |
| `App\Web\Bestellung`, `App\Web\Warenkorb` | `App\Web\Order`, `App\Web\Cart` | Namespace | |
| `Controller\Api\V1\Katalog`, `Api\V1\Request\Katalog`, `Api\V1\Response\Katalog` | `…\Catalog` | Namespace | „Katalog“ = öffentlicher Lesezugriff auf Artikel/Stammdaten → `Catalog` |
| `Api\V1\Request\Warenkorb`, `Response\Warenkorb` | `…\Cart` | Namespace | |
| `Api\V1\Response\Bestellung` | `Api\V1\Response\Order` | Namespace | |
| `tests/Unit/Architektur` | `tests/Unit/Architecture` | Test-Verzeichnis | |
| `tests/Functional/Web/Fehler` | `tests/Functional/Web/Error` | Test-Verzeichnis | |
| `templates/admin/ware`, `web/bestellung`, `web/warenkorb`, `web/customer/konto` | `admin/article`, `web/order`, `web/cart`, `web/customer/account` | Twig-Verzeichnisse | |

### Domänenbegriffe (Entities, Enums, Kernklassen)

| Deutsch | Englisch | Art/Fundstelle | Begründung bei Abweichung |
|---|---|---|---|
| Ware | `Article` | Entity `Ware`, Tabelle `ware` → `article` | Einzelstück (Unikat, einmal verkaufbar), nicht Katalogprodukt. `Article` bleibt wie in der Story; `Product` ist dem Typ-/Modellbegriff vorbehalten (siehe `ProductType`, `ProductModel`). Alternative `Item` verworfen (Kollision mit `CartItem`/`OrderItem`) |
| Warenkorb | `Cart` | Entity, Tabelle `warenkorb` → `cart` | |
| Warenkorbposition | `CartItem` | Entity, Tabelle `warenkorbposition` → `cart_item` | „Position“ = Zeile → `Item` (nicht `Position`, PostgreSQL `position` ist Funktionsname) |
| Bestellung | `Order` | Entity, Tabelle `bestellung` → `orders` | Tabelle im Plural wegen SQL-Reservewort `order`; Kollision `Doctrine\Common\Collections\Order` siehe Kollisionsprüfung |
| Bestellposition | `OrderItem` | Entity, Tabelle `bestellposition` → `order_item` | |
| Hersteller | `Manufacturer` | Entity, Tabelle `hersteller` → `manufacturer` | |
| Warentyp | `ProductType` | Entity, Tabelle `warentyp` → `product_type` | Typ/Kategorie des Artikels (z. B. Smartphone), „Product“ für alles oberhalb des Einzelstücks |
| Modell | `ProductModel` | Entity, Tabelle `modell` → `product_model` | Story schlug `Model` vor: Kollision mit `Nelmio\ApiDocBundle\Attribute\Model` (in allen Controllern importiert) |
| Version (Entity) | `ProductVersion` | Entity, Tabelle `version` → `product_version` | Story schlug `ModelVersion` vor. Kollision mit `Doctrine\ORM\Mapping\Version`, `Doctrine\Migrations\Version\Version`, `PHPUnit\Runner\Version`. `ProductVersion` passt zur Familie `Product*` |
| Farbe | `Color` | Entity, Tabelle `farbe` → `color` | |
| Zustand (Enum) | `ArticleCondition` | Enum `Ware\Zustand`, Spalte `zustand` → `condition` | Story: `Condition`. Zu allgemein, Kollision mit `Codeception\Step\Condition`; `condition` ist SQL-Standard-Reservewort, in PostgreSQL aber nicht reserviert (Details: Kollisionsprüfung `Condition`). Klasse deshalb `ArticleCondition`, Spalte `condition` |
| Zustand `Neu` / `SehrGut` / `Gut` / `Akzeptabel` / `Defekt` | `New` / `VeryGood` / `Good` / `Acceptable` / `Defective` | Enum-Fälle; Werte `neu`, `sehr_gut`, `gut`, `akzeptabel`, `defekt` → `new`, `very_good`, `good`, `acceptable`, `defective` | `case New` ist in PHP 8.5 erlaubt (geprüft). Wire-/DB-Werte ändern sich (F16b/c) |
| Stammdatum / Stammdaten | `MasterDataItem` / master data | Interface `Entity\Stammdatum`, `StammdatumResponse` → `MasterDataResponse`, Test `StammdatenTest` | Story: `ReferenceData`. „Stammdaten“ = Master Data (gebräuchlich). `ReferenceData` kollidiert gedanklich mit `Referenz` (id+name-Verweis) und `Symfony\…\Reference` |
| Eigenschaft | `ProductAttribute` | Entity, Tabelle `eigenschaft` → `product_attribute` | Gehört zum `ProductType` (z. B. Speicher). Story-Vorschlag bestätigt; nie als `Attribute` kürzen (PHP-Klasse `\Attribute`) |
| Eigenschaftswert | `ProductAttributeValue` | Entity, Tabelle `eigenschaftswert` → `product_attribute_value` | Wert einer Eigenschaft an einem Artikel |
| Eigenschaft `Datentyp` | `dataType` / `ProductAttributeDataType` | Enum `EigenschaftDatentyp`, Spalte `datentyp` → `data_type` | |
| Datentyp-Fälle `Text` / `Ganzzahl` | `Text` / `Integer` | Enum-Fälle; Werte `text`, `ganzzahl` → `text`, `integer` | `Int` wäre PHP-reserviert, `Integer` nicht |
| Eigenschaft: `einheit`, `pflicht` | `unit`, `required` | Spalten/Felder `einheit`, `pflicht` → `unit`, `required` | `pflicht` = Pflichtangabe, nicht „duty“ |
| Eigenschaftswert: `wertText`, `wertGanzzahl` | `valueText`, `valueInteger` | Spalten `wert_text`, `wert_ganzzahl` → `value_text`, `value_integer` | |
| Bestellstatus | `OrderStatus` | Enum `Bestellung\Bestellstatus`, Spalte `status` | |
| Bestellstatus `InBestellung` / `Bestellt` / `Abgebrochen` | `InProgress` / `Completed` / `Canceled` | Enum-Fälle; Werte `in_bestellung`, `bestellt`, `abgebrochen` → `in_progress`, `completed`, `canceled` | `Bestellt` heißt „abgeschlossen“ (Methode `abschliessen`, Feld `abgeschlossenAm`) → `Completed`, nicht `Ordered`/`Placed`; `InBestellung` = Bestellung läuft (Sperre aktiv, 60 min) → `InProgress` |
| Sperre (auf Artikel) | `Reservation` (`reserve`, `release`, `isReserved`) | `Ware::sperren`, `freigeben`, `isGesperrt`, `aktiveSperreVon`, Felder `lockedUntil`, `lockedBy` | Zeitlich befristete Vormerkung des Artikels für eine laufende Bestellung (60 min), Admin „Sperre freigeben“. Fachlich Reservierung, nicht „Lock“. Keine eigene Klasse: Felder am `Article` (`reservedUntil`, `reservedBy`). `Reservation` existiert nur in `Symfony\Component\RateLimiter` (nicht betroffen) |
| Sperrdauer | `RESERVATION_DURATION` | Konstante `Bestellung::SPERRDAUER` | |
| Sperrgrund | `UnavailabilityReason` | Enum `Bestellung\Sperrgrund` | Gibt an, warum ein Artikel nicht bestellbar ist (nicht nur „gesperrt“): `Unknown`, `Deleted`, `Sold`, `Reserved` |
| Sperrgrund `Unbekannt` / `Geloescht` / `Verkauft` / `Gesperrt` | `Unknown` / `Deleted` / `Sold` / `Reserved` | Enum-Fälle; Werte `unbekannt`, `geloescht`, `verkauft`, `gesperrt` → `unknown`, `deleted`, `sold`, `reserved` | |
| SperrRegel | `ReservationRule` | Klasse `Bestellung\SperrRegel`, Methode `bewerte` → `evaluate` | Prüft, ob ein Artikel für eine Bestellung reservierbar ist; liefert `?UnavailabilityReason` |
| Uebernahme (Session-Warenkorb → Customer-Warenkorb beim Login) | `CartMerge` | Klasse `Warenkorb\Uebernahme` → `CartMerger`; `UebernahmeInterface` → `CartMergerInterface`; `Uebernahmeergebnis` → `CartMergeResult` (`merged`, `rejected`); `UebernahmePosition` → `SessionCartItem`; `WarenkorbUebernahmeBeimLogin` → `GuestCartMergeListener`; `uebernehmen` → `merge`; Flash `warenkorb_uebernahme_abgelehnt` → `cart_merge_rejected` | Es werden Positionen in einen bestehenden Warenkorb zusammengeführt (Dubletten, Limit, verkaufte Artikel werden abgelehnt). `Takeover` (Story-Vorschlag) liest sich als Übernahme/Besitzwechsel und ist falsch |
| Entscheidung | `AddToCartVerdict` | Enum `Warenkorb\Entscheidung`; Methoden `wirfFallsAbgelehnt` → `throwIfRejected`, `alsAblehnungsgrund` → `toRejectionReason` | Ergebnis der Regelprüfung „darf Artikel in den Warenkorb?“ (kein Verwaltungsakt). Fälle: `Hinzufuegen` → `Add`, `BereitsVorhanden` → `AlreadyPresent`, `NichtGefunden` → `NotFound`, `Verkauft` → `Sold`, `Limit` → `LimitReached` |
| HinzufuegenRegel | `AddToCartRule` | Klasse, Methode `bewerte` → `evaluate` | |
| Hinzufuegeergebnis | `AddToCartResult` | Enum `Warenkorb\Hinzufuegeergebnis`; Fälle `Neu` → `Added`, `BereitsVorhanden` → `AlreadyPresent` | Tatsächliches Ergebnis des Hinzufügens (nicht der Prüfung); `Neu` wäre als `New` missverständlich |
| Ablehnung | `Rejection` | Klasse `Warenkorb\Ablehnung` (wareId, grund) → (`articleId`, `reason`) | |
| Ablehnungsgrund | `RejectionReason` | Enum; Fälle `NichtGefunden` / `Verkauft` / `Limit` → `NotFound` / `Sold` / `LimitReached`; Werte `nicht_gefunden`, `verkauft`, `limit` → `not_found`, `sold`, `limit_reached` | |
| Loeschbar | `SoftDeletable` | Interface `Entity\Loeschbar`; `isGeloescht` → `isDeleted`, `getGeloeschtAm` → `getDeletedAt`, `loeschen` → `markDeleted` | Rolle: Soft Delete (siehe Glossar „Soft Delete“); Methodennamen an `Customer` angeglichen |
| LoeschbarTrait | `SoftDeletableTrait` | Trait, Spalte `geloescht_am` → `deleted_at` | |
| AktivFindbar | `ActiveFindable` | Interface `Repository\AktivFindbar`; `findAktiv` → `findActive` | „Aktiv“ = nicht soft-gelöscht |
| StammdatenAbfrageTrait | `MasterDataQueryTrait` | Trait in `Repository` | |
| Seite (Ergebnisseite) | `ResultPage` | Klasse `Repository\Seite` (items, total), `ausAbfrage` → `fromQuery` | `Page` kollidiert mit `Doctrine\ORM\Tools\Pagination\Page`/`Codeception…\Page`; „Seite“ ist hier Teilmenge einer Liste, keine Web-Seite |
| Seitenwahl | `PageSelection` | Klasse `Web\Seitenwahl` (`seite`, `MAX_SEITE`, `seitenAnzahl`, `ausRequest`) → (`page`, `MAX_PAGE`, `pageCount`, `fromRequest`) | |
| SeitenResponse / SeitenAntwort | `PageResponse` / `PageResponseSchema` | `Api\V1\Response\SeitenResponse`, OpenAPI-Attribut `Api\OpenApi\SeitenAntwort` | Felder `items`, `page`, `limit`, `total` sind bereits englisch |
| WarenSortierung | `ArticleSorting` | Enum; Fälle `EingestelltAmDesc`, `PreisAsc`, `PreisDesc` → `ListedAtDesc`, `PriceAsc`, `PriceDesc`; Werte `eingestelltAm_desc`, `preis_asc`, `preis_desc` → `listed_at_desc`, `price_asc`, `price_desc`; `werte` → `values` | `eingestellt` = zum Verkauf eingestellt → `listed` |
| Feldfehler | `FieldErrors` | Klasse; `hinzufuegen(feld, meldung)` → `add(field, message)`, `werfenFallsVorhanden` → `throwIfAny` | Sammelt Feldfehler, kein einzelner Fehler |
| GeloeschtesStammdatum | `MasterDataDeleted` | Exception; `ausschliessen` → `assertNoneDeleted`, `referenz` → `reference`, `MELDUNG` → `MESSAGE` | Namen ohne `Exception`-Suffix wie `EmailAlreadyTaken` |
| ValidierteSpeicherung | `ValidatedPersister` | Service; `speichern` → `persist` | Rolle: validieren, dann speichern |
| WareVerkauft / WareGesperrt / WareNichtGefunden | `ArticleSold` / `ArticleReserved` / `ArticleNotFound` | Exceptions | `WareGesperrt::fuerPreisaenderung` → `forPriceChange`, `fuerLoeschen` → `forDeletion` |
| WarenkorbVoll / WarenkorbLeer / WarenNichtBestellbar | `CartFull` / `CartEmpty` / `ArticlesNotOrderable` | Exceptions | |
| BestellungNichtGefunden / Konflikt / Abgelaufen / Abgebrochen / BereitsAbgeschlossen | `OrderNotFound` / `OrderConflict` / `OrderExpired` / `OrderCanceled` / `OrderAlreadyCompleted` | Exceptions in `Bestellung\Exception` | |
| EigenschaftDatentypGesperrt | `ProductAttributeDataTypeLocked` | Exception | Hier ist „gesperrt“ = nicht mehr änderbar (Werte vorhanden), keine Reservierung → `Locked` |
| Bestelleingabe | `OrderItemInput` | Klasse (`wareId`, `warenkorbPreis`) → (`articleId`, `cartPrice`) | Eingabe für eine Bestellposition, analog `RegistrationInput` |
| WareEingabe / EigenschaftswertEingabe | `ArticleInput` / `ProductAttributeValueInput` | Klassen in `Ware\Pflege` | |
| Kaeufer | `Buyer` | Klasse (Customer oder Gast); `gast` → `guest`, `getBestellIdAusSession` → `getOrderIdFromSession`, `darfZugreifen` → `mayAccess` | |
| BestellDrosselung | `OrderThrottle` | Klasse; `schluesselFuerCustomer` → `keyForCustomer`, `schluesselFuerIp` → `keyForIp`, `abschluss` → `complete`, `verbrauchen` → `consume`; Limiter `bestellung_start`/`bestellung_abschluss` → `order_start`/`order_complete` | „Drosselung“ = Rate Limiting |
| BestellungStarten / BestellungAbschliessen / BestellungAbbrechen | `OrderStarter` / `OrderCompleter` / `OrderCanceler` | Services in `Bestellung`; `startenAusWarenkorb` → `startFromCart` | Substantiv-Services wie `PasswordChanger` (nicht `StartOrder`) |
| CustomerBestellung / SessionBestellung | `CustomerOrderFlow` / `GuestOrderFlow` | Services (starten/abschliessen/abbrechen für Customer bzw. Session) | `Session…` beschreibt Technik, die Rolle ist der Gast; „Flow“ trennt sie von der Entity `Order`. Anders als `SessionCart`: `GuestOrderFlow` ist ein Anwendungsfall (starten/abschließen/abbrechen für den Gast), `SessionCart` dagegen ein reiner Speicher des Gast-Warenkorbs in der Session (Technik ist hier die Rolle) |
| GastBestellungSitzung | `GuestOrderSession` | Klasse; `merken` → `remember`, `vergessen` → `forget` | |
| GastBestellungBeimLoginAbbrechen | `GuestOrderCancelListener` | Listener | |
| CustomerWarenkorb / SessionWarenkorb | `CustomerCart` / `SessionCart` | Services; Session-Key `warenkorb` → `cart`, `bestellung` → `order` | Paarig zu `GuestCart…` der Web-Schicht; `SessionCart` bleibt (Speicher-Service, Quelle der Daten ist die Session; Abgrenzung zu `GuestOrderFlow` siehe dort) |
| EigenerWarenkorb | `OwnCart` | `Warenkorb\Ansicht\EigenerWarenkorb` | |
| WarenkorbAnsicht / PositionsAnsicht / AnsichtBauer | `CartView` / `CartItemView` / `CartViewBuilder` | Klassen in `Cart\View`; `baue` → `build`, `eintraege` → `entries`, `eigeneBestellungId` → `ownOrderId` | `Bauer` = Builder |
| `positionId`, `wareId`, `preisSnapshot`, `aktuellerPreis`, `preisAbweichung`, `verfuegbar`, `gesperrt`, `inEigenerBestellung`, `hinzugefuegtAm` | `itemId`, `articleId`, `priceSnapshot`, `currentPrice`, `priceChanged`, `available`, `reservedByOther`, `inOwnOrder`, `addedAt` | PositionsAnsicht-Felder | `preisAbweichung` ist ein Bool „Preis hat sich geändert“ → `priceChanged` (statt `priceDeviation`). `gesperrt` = eine fremde Bestellung hält die Reservierung → `reservedByOther` (nicht `reserved`, siehe Zeile `gesperrt` unten) |
| Demo-Zugang / Zugaenge | `DemoAccess` / `DemoAccessList` | `Security\DemoZugang`, `tests\Support\DemoZugaenge` (Methoden `migration`, `umstellung` → `migration`, `conversion`) | „Zugang“ = Zugangsdaten → `Access`; `Account` ist das Konto des Customers (nicht dasselbe), daher nicht `DemoAccounts` |
| Konto | `Account` | Web-Controller `KontoController`, Routen `/konto…`; Customer-Code nutzt bereits `Account` (`AccountDeleter`) | |
| Bestätigung (E-Mail, Account) | `Verification` | `BestaetigungErneutSenden…` → `ResendVerification…`, Route `/registrierung/bestaetigen` | Passt zu vorhandenem `EmailVerification*`/`VerificationLink` |
| Bestätigung (Bestellung) | `OrderConfirmation` | `Web\Bestellung\Bestaetigung`; `ausBestellung` → `fromOrder`, `alsArray`/`ausArray` → `toArray`/`fromArray` | „Bestätigung“ hat zwei Bedeutungen (Verification vs. Confirmation) |
| Pflege (Datenpflege) | `Maintenance` | `WarePflege` → `ArticleMaintenance`, `StammdatenPflege` → `MasterDataMaintenance`, `ModellPflege`, `VersionPflege`, `EigenschaftPflege` → `ProductModelMaintenance`, `ProductVersionMaintenance`, `ProductAttributeMaintenance` | Admin-Anwendungsfälle (anlegen/ändern/löschen). `Management`/`Manager` nach Kriterium 4 vermieden |
| Referenz / Referenzen | `Reference` / `ReferenceResolver` | `ReferenzResponse` → `ReferenceResponse` (id+name), `Pflege\Referenzen` → `ReferenceResolver`, `aufloesen` → `resolve`, `zuordnungPruefen` → `assertAssignmentUnchanged`, `ZUORDNUNG_FIX` → `ASSIGNMENT_FIXED` | Klasse `Referenzen` ist ein Resolver; nicht mit `Symfony\…\Reference` verwechseln (nie als `Reference` ohne Suffix) |
| Admin (Web/API) | `Admin` | bereits englisch | |

### Web-Schicht (Quellen, Aktionen, Formulare)

| Deutsch | Englisch | Art/Fundstelle | Begründung bei Abweichung |
|---|---|---|---|
| BestellQuelle / BestellQuelleWahl | `OrderSource` / `OrderSourceSelector` | Interface, Auswahl-Service | „Quelle“ = wessen Bestellung (Customer oder Gast) → Strategie-Interface; `aktuelle` → `getCurrent`, `Wahl` → `Selector` |
| CustomerBestellQuelle / GastBestellQuelle | `CustomerOrderSource` / `GuestOrderSource` | Klassen | |
| WarenkorbQuelle / WarenkorbQuelleWahl / CustomerWarenkorbQuelle / GastWarenkorbQuelle | `CartSource` / `CartSourceSelector` / `CustomerCartSource` / `GuestCartSource` | Interface/Klassen in `Web\Warenkorb` | Methoden: `anzahl` → `count`, `anzeigen` → `show`, `wareIds` → `articleIds`, `hinzufuegen` → `add`, `entfernen` → `remove`, `leeren` → `clear` |
| BestellAktionen / WarenkorbAktionen | `OrderActions` / `CartActions` | Klassen; `tauschen` → `swap`, `alternativen` → `alternatives`, `liegtImWarenkorb` → `isInCart` | |
| BestellAntwort / WarenkorbAntwort | `OrderResponder` / `CartResponder` | Klassen; `nachAktion` → `afterAction`, `alsRedirect` → `asRedirect`, `zuVieleVersuche` → `tooManyAttempts` | Analog `ApiResponder`; „Antwort“ ist hier ein Response-Builder |
| BestellErgebnis | `OrderActionResult` | Klasse (`route`, `meldungen` → `messages`, `retryAfter`, `bestaetigung` → `confirmation`) | |
| BestellLage / BestellZustand | `OrderSituation` / `OrderStage` | Klasse + Enum in `Web\Bestellung` | „Lage“ = Momentaufnahme der Bestellung für die Anzeige. `BestellZustand` (Keine, Laeuft, Abgelaufen, Abgebrochen, Abgeschlossen) ≠ `OrderStatus` (persistiert): enthält abgeleitete Zustände → `OrderStage` (`None`, `InProgress`, `Expired`, `Canceled`, `Completed`) |
| LaufendeGastBestellung | `GuestOrderInProgress` | Klasse; `laeuft` → `isInProgress`, `lage` → `situation`, `laufendeId` → `inProgressId` | |
| WarenkorbMeldung | `CartMessage` | Enum: `Hinzugefuegt` → `Added`, `BereitsVorhanden` → `AlreadyPresent`, `NichtVerfuegbar` → `Unavailable`, `Voll` → `Full`, `Entfernt` → `Removed`, `NichtImWarenkorb` → `NotInCart`, `Geleert` → `Cleared`, `Getauscht` → `Swapped`, `FremdeVersion` → `DifferentVersion`, `TauschenVoll` → `SwapLimitReached`, `Gesperrt` → `Reserved`; `typ` → `type` | `FremdeVersion` = Tausch-Artikel gehört nicht zur selben Version, nicht „foreign“ |
| Formular-Klassen | `…FormData` | `RegistrierungFormular` → `RegistrationFormData`, `ProfilFormular` → `ProfileFormData`, `EmailAendernFormular` → `ChangeEmailFormData`, `PasswortAendernFormular` → `ChangePasswordFormData`, `PasswortVergessenFormular` → `ForgotPasswordFormData`, `NeuesPasswortFormular` → `ResetPasswordFormData`, `KontoLoeschenFormular` → `DeleteAccountFormData`, `BestaetigungErneutSendenFormular` → `ResendVerificationFormData`, `WareFormular` → `ArticleFormData` | Es sind Daten-Container der Symfony-Form; „Formular“ allein wäre mit `FormType` verwechselbar |
| Form-Types | `…Type` | `RegistrierungType` → `RegistrationType`, `ProfilType` → `ProfileType`, `EmailAendernType` → `ChangeEmailType`, `PasswortAendernType` → `ChangePasswordType`, `PasswortVergessenType` → `ForgotPasswordType`, `NeuesPasswortType` → `ResetPasswordType`, `KontoLoeschenType` → `DeleteAccountType`, `BestaetigungErneutSendenType` → `ResendVerificationType`, `WareType` → `ArticleType` | |
| WareFormFehler | `ArticleFormErrors` | Klasse; `zuordnen` → `mapToForm`, `ziel` → `target`, `FELDER` → `FIELDS` | |
| FormularAntwort | `FormResponseTrait` | Trait; `formAntwort` → `formResponse` | |
| Anmeldeziel / Ruecksprung | `LoginTarget` / `ReturnTarget` | Klassen; `pruefen` → `validate`, `ziel` → `target`, `AUSGESCHLOSSENE_PFADE` → `EXCLUDED_PATHS` | „Rücksprung“ = Redirect zur vorherigen Seite |
| BestehendeSitzung | `ExistingSession` | Klasse; `vorhanden` → `exists` | |
| LoginFehlermeldung | `LoginErrorMessage` | Klasse; `fuer` → `forError`, `standardText` → `defaultText` | |
| LayoutFunktionen / WarenkorbFunktionen / PreisFormat | `LayoutFunctions` / `CartFunctions` / `PriceFormat` | Twig-Klassen in `src/Twig` | |
| `flash_meldungen`, `warenkorb_ablehnungen`, `ware_reserviert`, `warenkorb_anzahl`, `bestellung_laeuft`, Filter `preis` | `flash_messages`, `cart_rejections`, `article_reserved`, `cart_count`, `order_in_progress`; Filter `price` | Twig-Funktionen | |
| WarenStory / AppStory | `ArticleStory` / `AppStory` | Foundry-Stories | |
| SerializerGruppen | `SerializerGroups` | Klasse; Konstanten `KATALOG` / `WARENKORB` / `BESTELLUNG` → `CATALOG` / `CART` / `ORDER`; Werte `katalog`, `warenkorb`, `bestellung` → `catalog`, `cart`, `order` | |
| ProblemDetailsErweiterungInterface | `ProblemDetailsExtensionInterface` | Interface; `getProblemErweiterungen` → `getProblemExtensions` | |

### Controller, Requests, Responses

| Deutsch | Englisch | Art/Fundstelle | Begründung bei Abweichung |
|---|---|---|---|
| `WareController`, `WarentypController`, `HerstellerController`, `ModellController`, `VersionController`, `FarbeController`, `EigenschaftController` (Admin und Katalog) | `ArticleController`, `ProductTypeController`, `ManufacturerController`, `ProductModelController`, `ProductVersionController`, `ColorController`, `ProductAttributeController` | `Controller\Api\V1\Admin\*`, `…\Katalog\*` → `…\Catalog\*`, `Controller\Web\Admin\WareController` | |
| `WarenkorbController`, `BestellungController` (API/Web) | `CartController`, `OrderController` | Controller | |
| Web-Customer: `KontoController`, `KontoLoeschenController`, `KontoPasswortController`, `PasswortController`, `RegistrierungController` | `AccountController`, `DeleteAccountController`, `ChangePasswordController`, `PasswordResetController`, `RegistrationController` | `Controller\Web\Customer` | `PasswortController` deckt „vergessen“ und „zurücksetzen“ ab → `PasswordResetController` |
| `WareRequest`, `EigenschaftRequest`, `EigenschaftswertRequest`, `ModellRequest`, `VersionRequest`, `WarenListFilterQuery`, `ModellKatalogQuery`, `VersionKatalogQuery`, `WarenKatalogQuery`, `PositionHinzufuegenRequest` | `ArticleRequest`, `ProductAttributeRequest`, `ProductAttributeValueRequest`, `ProductModelRequest`, `ProductVersionRequest`, `ArticleListFilterQuery`, `ProductModelCatalogQuery`, `ProductVersionCatalogQuery`, `ArticleCatalogQuery`, `AddCartItemRequest` | Request-DTOs | `zuEingabe` → `toInput`, `pruefeWert` → `validateValue`, `sortierung` → `sorting` |
| `WareResponse`, `EigenschaftResponse`, `EigenschaftswertResponse`, `ModellResponse`, `VersionResponse`, `StammdatumResponse`, `ReferenzResponse`, `KatalogWareResponse`, `KatalogModellResponse`, `KatalogVersionResponse`, `WarenkorbResponse`, `WarenkorbpositionResponse`, `WarenkorbWareResponse`, `BestellungResponse`, `BestellpositionResponse` | `ArticleResponse`, `ProductAttributeResponse`, `ProductAttributeValueResponse`, `ProductModelResponse`, `ProductVersionResponse`, `MasterDataResponse`, `ReferenceResponse`, `CatalogArticleResponse`, `CatalogProductModelResponse`, `CatalogProductVersionResponse`, `CartResponse`, `CartItemResponse`, `CartArticleResponse`, `OrderResponse`, `OrderItemResponse` | Response-DTOs | |
| `ware-verkauft`, `ware-gesperrt`, `ware-nicht-gefunden`, `warenkorb-voll`, `warenkorb-leer`, `waren-nicht-bestellbar`, `bestellung-konflikt`, `bestellung-nicht-gefunden`, `bestellung-abgelaufen`, `bestellung-abgebrochen`, `bestellung-abgeschlossen`, `eigenschaft-datentyp-gesperrt` | `/problems/article-sold`, `article-reserved`, `article-not-found`, `cart-full`, `cart-empty`, `articles-not-orderable`, `order-conflict`, `order-not-found`, `order-expired`, `order-canceled`, `order-completed`, `product-attribute-data-type-locked` | Problem-Types (URI) | `ProblemType`-Fälle folgen den Exception-Namen; `abgeschlossen` → `completed` (ohne `already`) |
| Problem-Detail-Erweiterung `waren` / `wareId` / `grund` | `articles` / `articleId` / `reason` | `WarenNichtBestellbarProblemDetails` → `ArticlesNotOrderableProblemDetails` | |

### Felder, Spalten, JSON (Fachbegriffe)

| Deutsch | Englisch | Art/Fundstelle | Begründung bei Abweichung |
|---|---|---|---|
| `name`, `id` | unverändert | | bereits englisch |
| `preis` | `price` | Spalte/JSON/Property | Ganzzahl in Cent |
| `beschreibung` | `description` | | |
| `summe` | `total` | Bestellung/Warenkorb-Summe | |
| `anzahl` | `count` | Warenkorb-Anzahl | |
| `positionen` | `items` | Collections in `Cart`, `Order`, Responses | Konsistent zu `CartItem`/`OrderItem` |
| `preisSnapshot` | `priceSnapshot` | | `Snapshot` bleibt |
| `warenkorbPreis` | `cartPrice` | `OrderItem` | Preis im Warenkorb zum Bestellzeitpunkt |
| `bestellpreis` | `orderPrice` | JSON | |
| `preisAbweichung` | `priceChanged` | JSON | siehe `PositionsAnsicht` |
| `aktuellerPreis` | `currentPrice` | JSON | |
| `eingestelltAm` | `listedAt` | Spalte `eingestellt_am` → `listed_at` | „Eingestellt“ = zum Verkauf eingestellt |
| `geaendertAm` | `updatedAt` | Spalte `geaendert_am` → `updated_at` | |
| `geloeschtAm` | `deletedAt` | Spalte `geloescht_am` → `deleted_at` | |
| `erstelltAm` / `angelegtAm` | `createdAt` | `Order`, `Cart` | |
| `laeuftAbAm` | `expiresAt` | Spalte `laeuft_ab_am` → `expires_at` | |
| `abgeschlossenAm` | `completedAt` | | |
| `verkauft`, `verkauftAm` | `sold`, `soldAt` | | |
| `hinzugefuegtAm` | `addedAt` | | |
| `bestellungId` / `bestellung_id` | `orderId` / `order_id` | | |
| `lockedUntil`, `lockedBy`, `locked`, `lockedBestellungId` | `reservedUntil`, `reservedBy`, `reserved`, `reservedByOrderId` | Spalten `locked_until`, `locked_by` → `reserved_until`, `reserved_by_id` | Heute schon englisch, aber Mischbegriff (Sperre/locked). Vereinheitlicht auf „Reservation“; ändert JSON-Felder (siehe Zweifelsfälle) |
| `verfuegbar` | `available` | JSON | |
| `gesperrt` (Anzeige) | `reserved` bzw. `reservedByOther` | JSON/Property | Admin-/Katalog-Response `locked` (Reservierung aktiv) → `reserved`; Warenkorb-Position `gesperrt` (eine fremde Bestellung hält die Reservierung, nicht die eigene) → `reservedByOther`; `inEigenerBestellung` deckt die eigene ab |
| `inEigenerBestellung` | `inOwnOrder` | JSON | |
| `wareId` / `ware_id` | `articleId` / `article_id` | | |
| `warentypId`, `herstellerId`, `modellId`, `versionId`, `farbeId`, `eigenschaftId` | `productTypeId`, `manufacturerId`, `productModelId`, `productVersionId`, `colorId`, `productAttributeId` | Spalten `…_id` entsprechend | |
| `warentyp`, `hersteller`, `modell`, `version`, `farbe`, `ware` (JSON-/Property-Referenzfelder `{id,name}`, Typ `ReferenzResponse`) | `productType`, `manufacturer`, `productModel`, `productVersion`, `color`, `article` | `WareResponse` (Admin), `KatalogWareResponse`, `WarenkorbWareResponse`, `WarenkorbpositionResponse.ware` (Position → `article`) | Regel: Referenzfeld = `…Id`-Feld ohne `Id` (`productTypeId` ↔ `productType`). Abweichung: bisher nicht erfasst; ändert API-JSON (F16c). Das Feld `id` der Warenkorbposition bleibt `id` |
| `warenkorb_id` | `cart_id` | Spalte | |
| `eigenschaftswerte` | `attributeValues` | JSON/Property | `ProductAttributeValue` → kurz `attributeValue` |
| `wert` | `value` | JSON/Eingabe | |
| `datentyp` | `dataType` | | |
| `einheit` | `unit` | | |
| `pflicht` | `required` | | |
| `zustand` | `condition` | | |
| `grund` | `reason` | | |
| `geloescht` (Filter) | `deleted` | `WarenListFilterQuery`; Web-Query `?geloescht=` (`Controller\Web\Admin\WareController`, `admin/ware/liste`) → `?deleted=` | |
| `verkauft` (Filter) | `sold` | | |
| `sort`-Wert `eingestelltAm_desc` | `listed_at_desc` | | |
| Query-Parameter `warentyp`, `hersteller`, `modell`, `version` | `productType`, `manufacturer`, `productModel`, `productVersion` | `*KatalogQuery` | |
| Query-Parameter `ziel` (Login-Rücksprung), `?geloescht=`, `?version=` (Admin-Web, Artikel-Formular) | `target`, `deleted`, `productVersion` | `templates/base.html.twig` (`path('web_login', {ziel: …})`), `LoginController` (`query->getString('ziel')`), `WareController::liste`/`::neu` | `ziel` = Anmeldeziel/Rücksprung → `target` (wie `LoginTarget::validate($target)`); `version` ist Query-Name des Katalogs → `productVersion` |
| CSRF-Token-IDs (`config/packages/csrf.yaml`, `stateless_token_ids`) | `article_delete`, `cart`, `order` | `ware_loeschen`, `warenkorb`, `bestellung` | Bereits englisch und unverändert: `submit`, `authenticate`, `logout` (Symfony-Standard; per Grep in `src/`, `templates/`, `config/` keine weiteren Token-IDs). Config, Controller (`pruefeCsrf` → `assertCsrf`; `isCsrfTokenValid(id: …)`) und Templates (`csrf_token('…')` in `admin/ware/liste`, `web/warenkorb/_inhalt`, `web/shop/_in_warenkorb`, `web/warenkorb/alternativen`, `web/bestellung/uebersicht`) gemeinsam umbenennen |
| Salutation `Herr` / `Frau` / `Divers`, Werte `herr`, `frau`, `divers` | `Mr` / `Ms` / `Diverse`, `mr`, `ms`, `diverse` | `Customer\Salutation` | Anrede-Fälle sind deutsch; ändert API-/DB-Werte (Zweifelsfall) |
| Customer `Anrede`, `Vorname`, `Nachname`, `Geburtstag` | `salutation`, `firstName`, `lastName`, `birthday` | bereits englisch | |
| `bestellung_start`, `bestellung_abschluss` | `order_start`, `order_complete` | Rate-Limiter-Namen | |
| `warenkorb`, `bestellung`, `bestellung_bestaetigung`, `warenkorb_uebernahme_abgelehnt` | `cart`, `order`, `order_confirmation`, `cart_merge_rejected` | Session-Keys / Flash-Typen | |
| `idx_ware_eingestellt_am` → `idx_article_listed_at`, `uniq_warenkorb_customer` → `uniq_cart_customer`, `uniq_warenkorbposition_warenkorb_ware` → `uniq_cart_item_cart_article`, `uniq_bestellposition_bestellung_ware` → `uniq_order_item_order_article`, `idx_bestellung_customer_status` → `idx_orders_customer_status`, `uniq_eigenschaftswert_ware_eigenschaft` → `uniq_product_attribute_value_article_attribute`, `uniq_version_modell_name` → `uniq_product_version_model_name`, `uniq_eigenschaft_warentyp_name` → `uniq_product_attribute_product_type_name`, `uniq_warentyp_name` → `uniq_product_type_name`, `uniq_farbe_name` → `uniq_color_name`, `uniq_hersteller_name` → `uniq_manufacturer_name` | abgeleitet aus Tabellen- und Spaltennamen | DB-Indizes / Constraints | |

### Methoden (Verben)

| Deutsch | Englisch | Art/Fundstelle | Begründung bei Abweichung |
|---|---|---|---|
| `Ware::aendern`, `Eigenschaft::aendern`, `…::aendereDatentyp` | `update`, `changeDataType` | Methoden | |
| `Ware::verkaufen` | `markSold` | | Setzt Verkauf an der Entity, keine Fachhandlung „verkaufen“ |
| `Ware::sperren` / `freigeben` / `isGesperrt` / `aktiveSperreVon` | `reserve` / `release` / `isReserved` / `getActiveReservationOrder` | | |
| `Ware::setzeEigenschaftswert`, `ersetzeEigenschaftswerte`, `entferneEigenschaftswert`, `eigenschaftswerteNachName` | `setAttributeValue`, `replaceAttributeValues`, `removeAttributeValue`, `attributeValuesByName` | | |
| `validiereEigenschaftswerte`, `validiereVerkauf`, `validiereDatentyp` | `validateAttributeValues`, `validateSale`, `validateDataType` | | |
| `Warenkorb::enthaelt`, `anzahlPositionen`, `hinzufuegen`, `entferne`, `entferneWaren` | `contains`, `itemCount`, `add`, `remove`, `removeArticles` | | `MAX_POSITIONEN` → `MAX_ITEMS` |
| `Bestellung::positionHinzufuegen`, `abschliessen`, `abbrechen`, `isAbgelaufen`, `beenden`, `aufSekunden` | `addItem`, `complete`, `cancel`, `isExpired`, `finish`, `truncateToSeconds` | | `MAX_POSITIONEN` → `MAX_ITEMS` |
| `Stammdatum::umbenennen` | `rename` | | |
| `Eigenschaft`-Collection `eigenschaftHinzufuegen` | `addAttribute` | `Warentyp` | |
| `findeSeite`, `findeKatalogSeite`, `findeAlleAktiv`, `findAktiv`, `findAktivMitDetails`, `findMitDetails`, `findNachIds`, `findFuerCustomer`, `legeAnFallsFehlt`, `gehoertCustomer`, `findOderLegeAnGesperrt`, `findPositionenAktuell`, `zaehleFuerCustomer`, `leereFuerCustomer`, `findLaufendeFuerCustomer`, `findLaufendeIdFuerCustomer`, `findMitPositionenUndWaren` | `findPage`, `findCatalogPage`, `findAllActive`, `findActive`, `findActiveWithDetails`, `findWithDetails`, `findByIds`, `findForCustomer`, `createIfMissing`, `belongsToCustomer`, `findOrCreateLocked`, `findItemsWithCurrentData`, `countForCustomer`, `clearForCustomer`, `findInProgressForCustomer`, `findInProgressIdForCustomer`, `findWithItemsAndArticles` | Repository-Methoden | `…Gesperrt` bedeutet hier DB-Lock (Pessimistic Lock), keine Reservierung → `findOrCreateLocked` bleibt bei `Locked` |
| `sortierteAbfrage`, `listenAbfrage`, `detailAbfrage`, `laufendeAbfrage` | `sortedQuery`, `listQuery`, `detailQuery`, `inProgressQuery` | | `Abfrage` → `Query` |
| `hinzufuegen`, `entfernen`, `anzahl`, `wareIds`, `entferneWare`, `leeren`, `anzeigen`, `eigener`, `eigenerMitId`, `anlegen`, `gehoertCustomer` | `add`, `remove`, `count`, `articleIds`, `removeArticle`, `clear`, `show`, `findOwn`, `findOwnById`, `create`, `belongsToCustomer` | `CustomerWarenkorb`-Methoden | |
| `hinzufuegen`, `entfernen`, `entferneWaren`, `leeren`, `anzeigen`, `positionen`, `lese`, `speichere` | `add`, `remove`, `removeArticles`, `clear`, `show`, `items`, `read`, `save` | `SessionWarenkorb`-Methoden | |
| `…Pflege::anlegen` / `aendern` / `loeschen` | `create` / `update` / `delete` | | `sperreBis` → `reservedUntil`, `versionAufloesen` → `resolveVersion`, `werteAufloesen` → `resolveValues`, `eigenschaftAufloesen` → `resolveAttribute`, `unveraendert` → `isUnchanged` |
| `EigenschaftDatentyp::passt` / `values` | `matches` / `values` | | |
| Kleinbegriffe in Methoden | `jetzt` → `now`, `findeAlte` (`OrderStarter`, liefert die schon laufende Bestellung des Käufers) → `findExistingInProgress`, `ausfuehren` → `execute`, `startenInTransaktion` → `startInTransaction`, `keineBestellung` → `noOrder`, `fehler` → `error`, `nichtBestellbarText` → `notOrderableText`, `grundText` → `reasonText`, `vergessenMitMeldung` → `forgetWithMessage` | | |

### Routen, URLs, Templates, Config (Web)

| Deutsch | Englisch | Art/Fundstelle | Begründung bei Abweichung |
|---|---|---|---|
| Route `web_warenkorb`, `…_hinzufuegen`, `…_entfernen`, `…_leeren`, `…_alternativen`, `…_tauschen` | `web_cart`, `web_cart_add`, `web_cart_remove`, `web_cart_clear`, `web_cart_alternatives`, `web_cart_swap` | Pfade `/warenkorb`, `/hinzufuegen/{id}`, `/entfernen/{id}`, `/leeren`, `/alternativen/{id}`, `/tauschen/{alt}/{neu}` → `/cart`, `/add/{id}`, `/remove/{id}`, `/clear`, `/alternatives/{id}`, `/swap/{current}/{replacement}` | Platzhalter `alt`/`neu` → `current`/`replacement` (`new` ist PHP-Schlüsselwort) |
| Route `web_bestellung`, `…_starten`, `…_abbrechen`, `…_abschliessen`, `…_bestaetigung` | `web_order`, `web_order_start`, `web_order_cancel`, `web_order_complete`, `web_order_confirmation` | Pfade `/bestellung`, `/starten`, `/abbrechen`, `/abschliessen`, `/bestaetigung` → `/order`, `/start`, `/cancel`, `/complete`, `/confirmation` | |
| Route `web_shop`, `web_shop_detail` | unverändert; Pfad `/waren/{id}` → `/articles/{id}` | | |
| Route `web_registrierung`, `web_email_verification`, `web_bestaetigung_erneut_senden`, `web_login`, `web_passwort_vergessen`, `web_password_reset` | `web_registration`, `web_email_verification`, `web_resend_verification`, `web_login`, `web_forgot_password`, `web_password_reset` | Pfade `/registrierung`, `/registrierung/bestaetigen`, `/registrierung/bestaetigung-erneut-senden`, `/passwort-vergessen`, `/passwort-zuruecksetzen` → `/registration`, `/registration/verify`, `/registration/resend-verification`, `/forgot-password`, `/reset-password` | |
| Route `web_konto`, `…_profil`, `…_email`, `…_passwort`, `…_loeschen` | `web_account`, `web_account_profile`, `web_account_email`, `web_account_password`, `web_account_delete` | Pfade `/konto`, `/konto/profil`, `/konto/email`, `/konto/passwort`, `/konto/loeschen` → `/account`, `/account/profile`, `/account/email`, `/account/password`, `/account/delete` | |
| Route `admin_waren_liste`, `…_neu`, `…_bearbeiten`, `…_loeschen` | `admin_articles_list`, `admin_articles_new`, `admin_articles_edit`, `admin_articles_delete` | Pfade `/admin/waren`, `/neu`, `/{id}/bearbeiten`, `/{id}/loeschen` → `/admin/articles`, `/new`, `/{id}/edit`, `/{id}/delete` | |
| `/api/v1/waren`, `/warentypen`, `/hersteller`, `/modelle`, `/versionen`, `/farben`, `/eigenschaften`, `/me/warenkoerbe`, `/me/bestellungen`; Unterrouten `POST /me/bestellungen/{id}/abschliessen` (Route `abschliessen`), `POST /me/warenkoerbe/{id}/positionen` (`positionen_add`), `DELETE /me/warenkoerbe/{id}/positionen/{positionId}` (`positionen_remove`); Routen-Aktionen `starten`, `abbrechen`; Admin unter `/api/v1/admin/waren`, `/warentypen`, `/hersteller`, `/modelle`, `/versionen`, `/farben`, `/eigenschaften` | `/api/v1/articles`, `/product-types`, `/manufacturers`, `/product-models`, `/product-versions`, `/colors`, `/product-attributes`, `/me/carts`, `/me/orders`; Unterrouten `POST /me/orders/{id}/complete` (Route `complete`), `POST /me/carts/{id}/items` (`items_add`), `DELETE /me/carts/{id}/items/{itemId}` (`items_remove`); Routen-Aktionen `start`, `cancel`; Admin unter `/api/v1/admin/articles`, `/product-types`, `/manufacturers`, `/product-models`, `/product-versions`, `/colors`, `/product-attributes` (unverändert: `/admin/login`, `/admin/logout`, `/admin/me`, `/admin/token/refresh`); Routennamen `api_v1_katalog_*` → `api_v1_catalog_*`, `api_v1_admin_waren_*` → `api_v1_admin_articles_*`, `api_v1_me_warenkoerbe_*` → `api_v1_me_carts_*`, `api_v1_me_bestellungen_*` → `api_v1_me_orders_*` | API-Pfade und -Routen | Umsetzung in F16c. Das JSON-Feld `id` der Position bleibt `id`; nur der Pfad-Platzhalter `{positionId}` heißt `{itemId}`. Controller-Methoden `positionenAdd`/`positionenRemove` → `addItem`/`removeItem`. Firewall `katalog` → `catalog`, Pattern siehe „Config-Bezeichner“ |
| `_flash_bereich`, `_flash_meldung`, `_warenkorb_ablehnungen` (Wurzel `templates/`), `web/_warenkorb_badge`, `admin/ware/{formular,liste,version_waehlen}`, `web/bestellung/{bestaetigung,uebersicht,zu_viele_versuche}`, `web/customer/{bestaetigung_erneut_senden,bestaetigung_fehlgeschlagen,passwort_vergessen,passwort_zuruecksetzen,passwort_zuruecksetzen_fehlgeschlagen,registrierung}`, `web/customer/konto/{email,loeschen,passwort,profil,uebersicht}`, `web/shop/{_eigenschaftswerte,_in_warenkorb,liste}`, `web/warenkorb/{_inhalt,aktion.stream,alternativen,seite}` | `_flash_area`, `_flash_message`, `_cart_rejections`, `web/_cart_badge`, `admin/article/{form,list,select_version}`, `web/order/{confirmation,overview,too_many_attempts}`, `web/customer/{resend_verification,verification_failed,forgot_password,reset_password,reset_password_failed,registration}`, `web/customer/account/{email,delete,password,profile,overview}`, `web/shop/{_attribute_values,_add_to_cart,list}`, `web/cart/{_content,action.stream,alternatives,page}`; Verzeichnisse `admin/ware` → `admin/article`, `web/bestellung` → `web/order`, `web/warenkorb` → `web/cart`, `web/customer/konto` → `web/customer/account` | Twig-Templates | `version_waehlen` → `select_version`. Unverändert (bereits englisch/neutral): `base`, `admin/layout`, `admin/login`, `web/customer/login`, `web/_pagination`, `web/shop/detail`, `bundles/TwigBundle/Exception/error*`. Per Glob gegen alle 38 Dateien unter `templates/` abgeglichen |
| Formularnamen (`getBlockPrefix`-Übergänge aus F16b) `registrierung`, `profil`, `email_aendern`, `passwort_aendern`, `passwort_vergessen`, `konto_loeschen`, `bestaetigung_erneut_senden`, `neues_passwort`, `ware`; Felder `farbeId`, `zustand`, `preis`, `beschreibung`, `eigenschaftswerte`, `version`, `bestaetigung` | Symfony-Default ohne `getBlockPrefix()`: `registration`, `profile`, `change_email`, `change_password`, `forgot_password`, `delete_account`, `resend_verification`, `reset_password`, `article`; Felder `colorId`, `condition`, `price`, `description`, `attributeValues`, `productVersion`, `confirmed` | `src/Form/*` | Feldname = Property-Name (kein `property_path`) |
| HTML-IDs, Turbo-Targets, CSS-Klassen, Twig-Block: `#flash-meldungen`, `#warenkorb-badge`, `#warenkorb-inhalt`, `#warenkorb-summe`, `#position-{id}`, Frame `tauschen-{id}`, `#bestellung-summe`, `#bestellung-gesperrt-bis`, `#shop-sortierung`, `#ware-{id}`, `#ware-detail`, `#loeschen-{id}`, `#loeschen-titel-{id}`, `form.entfernen`/`bestellen`/`leeren`, Block `navbar_rechts` | `#flash-messages`, `#cart-badge`, `#cart-content`, `#cart-total`, `#item-{id}`, Frame `swap-{id}`, `#order-total`, `#order-reserved-until`, `#shop-sorting`, `#article-{id}`, `#article-detail`, `#delete-{id}`, `#delete-title-{id}`, `form.remove`/`order`/`clear`, Block `navbar_right` | `templates/` | IDs kebab-case. `#item-{id}` gemeinsam für Warenkorb- und Bestellposition |
| Web-Query-Parameter `ziel`, `geloescht`, `version` | `target`, `deleted`, `productVersion` | Login, Admin-Liste, Admin „Ware anlegen“ | wie API-Query-Parameter camelCase |
| Konvention Web-URLs | Pfade englisch, kebab-case; Sammlungen im Plural (`/articles`, `/admin/articles`), Einzelressource je Nutzer/Session im Singular (`/cart`, `/order`, `/account`) | Web-Controller | alte deutsche URLs ohne Weiterleitung (E1-F16d) |
| Translation-Keys | keine; es gibt kein Translation (`translations/` fehlt, `symfony/translation` nicht im Tech-Stack, Texte stehen direkt in Twig, E2-F1) | Hinweis | Nur falls später nach Rückfrage Translation eingeführt wird: Keys englisch, Werte deutsch (z. B. `cart.added`). Bis dahin keine Translation-Keys anlegen |
| Stimulus / Assets | keine deutschen Bezeichner (`csrf_protection_controller` bereits englisch) | `assets/` | |
| Firewall `katalog` (Pattern `^/api/v1/(waren\|warentypen\|hersteller\|modelle\|versionen\|farben)(/\|$)`); Limiter `bestellung_start`/`bestellung_abschluss`; Alias `App\Warenkorb\UebernahmeInterface`; CSRF-Token-IDs (`csrf.yaml`) | Firewall `catalog` mit Pattern `^/api/v1/(articles\|product-types\|manufacturers\|product-models\|product-versions\|colors)(/\|$)`; Limiter `order_start`/`order_complete`; Alias `App\Cart\CartMergerInterface`; Token-IDs `article_delete`, `cart`, `order`; Rate-Limiter-Kommentare englisch | `config/packages/security.yaml` (auch `default_target_path: admin_waren_liste` → `admin_articles_list`), `rate_limiter.yaml`, `csrf.yaml`, `services.yaml`, `nelmio_api_doc.yaml` (Schema `WarenNichtBestellbarProblemDetails`) | `\|` im Pattern = Regex-Alternation (nur wegen der Markdown-Tabelle maskiert). Pattern der Admin-Firewalls `^/api/v1/admin(/\|$)` und `^/api/v1/admin/login$` sowie `access_control` (`^/api/v1/admin/(login\|token/refresh)$`) bleiben; `/product-attributes` ist im bisherigen Katalog-Pattern nicht enthalten (`/eigenschaften` fehlt) und bleibt es |

### Wortstämme (allgemeines Vokabular)

Gilt für alle Bezeichner, die in den Tabellen oben nicht einzeln stehen (Variablen, Parameter, private Methoden, Testhelfer, Test-Methoden-Sätze, Kommentare).

| Deutsch | Englisch | Art/Fundstelle | Begründung bei Abweichung |
|---|---|---|---|
| abbrechen, Abbruch, abgebrochen | cancel, cancellation, canceled | Verb/Stamm | US-Schreibweise |
| abgelaufen, Ablauf, Ablaufzeitpunkt | expired, expiry, expiresAt | | |
| abgeschlossen, abschliessen | completed, complete | | |
| abgelehnt, Ablehnung | rejected, rejection | | |
| Abfrage | query | | |
| Aktion(en) | action(s) | | |
| aktiv, aktuell | active, current | | `aktuell` = momentan |
| Alternativen | alternatives | | Artikel derselben Version zum Tauschen |
| alt / neu (Tausch) | current / replacement | Parameter | `new` reserviert |
| anlegen, angelegt | create, created | | |
| Anrede | salutation | | |
| anzeigen, anzeige | show, display | | |
| aufloesen | resolve | | |
| Ausschluss, ausschliessen | exclude, assert | | siehe `MasterDataDeleted` |
| anmelden, Anmeldung, abmelden | sign in / login, logout | Stamm | `Anmeldeziel` → `LoginTarget`; „Wiederanmeldung“ → re-login |
| Anfrage, Eintrag, Besitzer | request, entry, owner | Stamm | |
| Reihenfolge, Sortierung | order (sequence), sorting | Stamm | `order` nur in Prosa/Variablen, nie als Spalte (PG-reserviert); Enum `ArticleSorting` |
| Wiederholung (Passwort) | confirmation (`passwordConfirmation`) bzw. repeat | Stamm | je nach Kontext |
| Auswahl (Auswahlliste im Formular) | options (Choice-Liste); `…Auswahl` → `…Options` | Stamm | Gemeint ist die Optionsliste für ein `<select>`, nicht die Handlung „Wahl/Selection“ (`Wahl` bleibt `Selector` bei `…QuelleWahl`) |
| Bauer, bauen | builder, build | | |
| bearbeiten | edit | | |
| bereits vorhanden | already present | | |
| bestätigt, Bestätigung | verified / confirmed | | Konto: verification; Bestellung: confirmation |
| bewerten | evaluate | | |
| Beschriftung, Bezeichnung | label, designation | | |
| Betrag | amount | | |
| Datenbank, Daten | database, data | | |
| Domäne, domänenbezogen | domain | Stamm | `domaenenProblem` → `domainProblem` |
| Drosselung | throttling | | |
| Eingabe | input | | |
| Einheit | unit | | |
| entfernen | remove | | |
| Ergebnis | result | | |
| erneut | again, resend | | |
| Fehler, Fehlermeldung, Fehlerseiten | error, error message, error pages | | |
| Feld | field | | |
| fremd | other/foreign (owner) | | je nach Kontext `other` |
| Frontend/Startseite | frontend, home | | |
| Gast | guest | | |
| Gruppe (Serializer, Test) | group | Stamm | `GruppenFixture` → `GroupFixture`; Serializer-Gruppen siehe `SerializerGroups` |
| gehört | belongs | | |
| geladen, laden | loaded, load | | |
| geleert, leeren | cleared, clear | | |
| geloescht, loeschen | deleted, delete | | |
| gueltig, ungueltig | valid, invalid | | |
| hinzufuegen | add | | |
| Kasse | checkout | | in Test-/Kommentartext |
| Konflikt | conflict | Stamm | `FlushKonflikt` → `FlushConflict`; `OrderConflict` |
| Kunde, Nutzer, Benutzer | customer, user | | `customer` im Fachcode, `user` in Security |
| Lage | situation | | |
| eigen, eigener | own | Stamm | `eigener`/`eigenerMitId`/`eigenerAus` → `findOwn`/`findOwnById`/`buildOwn`; `inEigenerBestellung` → `inOwnOrder`; Gegenteil `fremd` → `other` |
| laufend, laeuft | in progress, isInProgress | | |
| Liste | list | | |
| merken, vergessen | remember, forget | | |
| Meldung | message | | |
| Muster-/Beispielware | sample article | | `Beispielware` → `sampleArticle` |
| Pflicht | required | | |
| pruefen | check/validate | | je nach Rolle |
| Quelle | source | | |
| Registrierung | registration | | |
| Regel | rule | | |
| senden, erneut senden | send, resend | Stamm | `erneutSenden` → `resend`; E-Mail-Versand `sendEmail…` bleibt |
| Rücksprung | return target | | |
| Schlüssel | key | | |
| Seite | page | | |
| Sitzung | session | | |
| speichern, Speicherung | persist/save, persistence | | |
| starten | start | | |
| tauschen | swap | | Variante tauschen |
| Titel, Text | title, text | | |
| Testdaten | test data | Stamm | `WareTestdaten` → `ArticleTestData`; Beispieldaten `sample…` |
| Übersicht | overview | Stamm | Controller-Action `uebersicht` → `showOverview`, Template `uebersicht` → `overview` |
| übernehmen | merge | | siehe `CartMerge` |
| umbenennen | rename | | |
| unbekannt | unknown | | |
| verfügbar | available | | |
| Verkauf, verkauft | sale, sold | | |
| Versuch | attempt | | |
| voll | full | | |
| Wahl | selection/selector | | |
| Wert | value | | |
| Zugriff/Zugang | access | | |
| Zuordnung, zuordnen | assignment, map | | |
| zurücksetzen | reset | | |
| Zustand (Anzeige/Phase) | stage/state | | nur `ArticleCondition` = Zustand der Ware |

### Testsupport und Methoden-Reste

Ableitungsregel: Test-/Support-Klassen, Traits und Fixtures werden aus Wortstämmen und Mapping-Zeilen gebildet; Suffixe `Test`, `Cest`, `Trait`, `Factory`, `Fixture` bleiben. Foundry-Factories = Entity-Name + `Factory`. Stichprobe per Grep über Bezeichner in `src/`, `tests/`, `config/` (Klassen, Methoden, Properties, Konstanten): verbleibende deutsche Wörter stehen nur in Test-Methoden-Sätzen und Kommentaren (Regel: Test-Methoden, siehe Querschnittsregeln) und werden aus den Stämmen abgeleitet.

| Deutsch | Englisch | Art/Fundstelle | Begründung bei Abweichung |
|---|---|---|---|
| `FlushKonflikt` | `FlushConflict` | `tests/Support` | Stamm `Konflikt` |
| `WareTestdaten` | `ArticleTestData` | `tests/Support` | Stämme `Ware` → `Article`, `Testdaten` → `test data` |
| `GruppenFixture` | `GroupFixture` | `tests/Support/Fixture` | Stamm `Gruppe` |
| `AcceptanceDatenbank` | `AcceptanceDatabase` | `tests/Support/Helper` | Stamm `Datenbank` |
| `GastWarenkorbTrait`, `BestellungServicesTrait` | `GuestCartTrait`, `OrderServicesTrait` | `tests/Support`, `tests/Integration/Bestellung` | Stämme `Gast`, `Warenkorb`, `Bestellung` |
| `…Cest` (Acceptance) | gleiche Suffixe, Präfix aus Stammtabelle: `CustomerAuthCest`, `GastWarenkorbLoginBestellungCest` → `GuestCartLoginOrderCest`, `KontoCest` → `AccountCest`, `StartseiteCest` → `HomeCest` | `tests/Acceptance` | Stamm `Startseite` → `home` |
| `WareFactory`, `WarenkorbFactory`, `WarenkorbpositionFactory`, `BestellungFactory`, `WarentypFactory`, `HerstellerFactory`, `ModellFactory`, `VersionFactory`, `FarbeFactory`, `EigenschaftFactory`, `EigenschaftswertFactory`, `CustomerFactory` | `ArticleFactory`, `CartFactory`, `CartItemFactory`, `OrderFactory`, `ProductTypeFactory`, `ManufacturerFactory`, `ProductModelFactory`, `ProductVersionFactory`, `ColorFactory`, `ProductAttributeFactory`, `ProductAttributeValueFactory`, `CustomerFactory` (unverändert) | `tests/Factory` | Entity-Name + `Factory` |
| `farbeAuswahl`, `versionAuswahl`, `findeAuswahl` | `colorOptions`, `versionOptions`, `findOptions` | `Web\Admin\WareController`, `VersionRepository` | Stamm `Auswahl` → `options`; `findeAuswahl` → `findOptions` (Verb `find`) |
| `erneutSenden` | `resend` | `RegistrierungController` (Web) | Stamm `senden` |
| `domaenenProblem` | `mapDomainProblem` | `ProblemDetailsExceptionListener` (liefert `?Response`) | Verb statt Substantiv |
| `uebersicht` (Controller-Action) | `showOverview` | `BestellungController`, `KontoController` (Web) | Verb; Route-/Template-Name `overview` |
| `eigenerAus` | `buildOwn` | `CustomerWarenkorb` (privat) | baut `OwnCart` aus Entity |
| `positionenAdd`, `positionenRemove` | `addItem`, `removeItem` | API `WarenkorbController`/`CartController` | Routen `items_add`/`items_remove` bleiben getrennt vom Methodennamen |
| `getBestellIdAusSession`, `hatAblehnungen` | `getOrderIdFromSession`, `hasRejections` | `Kaeufer` → `Buyer`, `Uebernahmeergebnis` → `CartMergeResult` | Stamm `aus` → `from`, `Ablehnung` → `rejection` |
| `…Aus…` (Namensteil `aus` = „aus/von“) | `…From…` | Stamm | `ausRequest` → `fromRequest`, `ausBestellung` → `fromOrder` |

### Kollisionsprüfung

| Name | Kollision | Lösung |
|---|---|---|
| `Order` (Entity) | `Doctrine\Common\Collections\Order` (Enum für Criteria), SQL-Reservewort `order` (PostgreSQL reserviert) | Tabelle `orders`; in Dateien, die `Criteria` nutzen, `use … Order as CollectionOrder`; DQL-Alias nie `order`, nur `o`; im DQL immer `Order::class` |
| `Version` | `Doctrine\ORM\Mapping\Version`, `Doctrine\Migrations\Version\Version`, `PHPUnit\Runner\Version` (und generierte `Version2026…`-Migrationsklassen) | `ProductVersion`, Tabelle `product_version` |
| `Model` | `Nelmio\ApiDocBundle\Attribute\Model` (in Controllern importiert) | `ProductModel`, Tabelle `product_model` |
| `Condition` | `Codeception\Step\Condition` (Klassenname); `condition` SQL-Standard-Reservewort, in PostgreSQL nicht reserviert (Spaltenname) | `ArticleCondition`; Spalte `condition` bleibt, Hinweis in F16b: Spalte im Mapping quoten, falls Doctrine meldet (Herleitung: Domänenbegriffe, Zeile „Zustand (Enum)“) |
| `Page` | `Doctrine\ORM\Tools\Pagination\Page`, `Codeception\…\Constraint\Page` | `ResultPage`, `PageSelection` |
| `Color` | `Symfony\Component\Console\Color`, `PHPUnit\Util\Color` | nur Namensraum-Konflikt bei Import, im App-Code nicht importiert; Entity `App\Entity\Color` belassen |
| `Reservation` | `Symfony\Component\RateLimiter\Reservation` | Kein Klassenname `Reservation` in App; nur `ReservationRule`, `reserve`, `reservedUntil` |
| `Reference` | `Symfony\Component\DependencyInjection\Reference` | nur mit Suffix (`ReferenceResponse`, `ReferenceResolver`) |
| `View` | `Doctrine\DBAL\Schema\View` | nur als Namespace `App\Cart\View`, Klassen `CartView`, `CartItemView` |
| `Source`, `Input` | `PHPUnit…\Source`, `Symfony\Component\Console\Input\Input` | nur mit Präfix (`OrderSource`, `OrderItemInput`) |
| `ProductAttribute` | `\Attribute` (PHP) | nie als `Attribute` kürzen; kein `use` von `Attribute` im selben Namespace |
| `New` (Enum-Fall), `Integer` | PHP-Schlüsselwort `new` (`Int` wäre reserviert, `Integer` nicht) | Enum-Fälle dürfen reserviert sein (mit PHP 8.5 geprüft); `New`/`Integer` bleiben |
| `Text`, `Integer` (Enum-Fälle); `status`, `name`, `type` (Spalten/Properties) | In PG nicht reserviert; als Klassennamen nicht verwendet. `Int`/`Float`/`Bool`/`String`/`Object`/`Mixed`/`Null` sind PHP-reserviert | Die reservierten Namen werden weder als Klasse noch als Enum-Fall verwendet; die genannten nicht reservierten bleiben als Fall bzw. Spalte erlaubt |
| Spalten | PG-reserviert: `order`, `user`, `group`, `limit`, `offset`, `table`, `column`, `default`, `check`, `references`, `desc`, `asc`, `end`, `primary`, `unique`, `both`, `grant` | Keine Spalte so benannt (`total` statt `sum`, `reason`, `required`, `unit`, `condition` sind frei bzw. nicht reserviert) |
| Tabellen | `orders` (Plural wegen `order`), `user` nicht verwendet (`customer`) | `orders`; übrige Tabellen Singular: `article`, `cart`, `cart_item`, `order_item`, `product_type`, `product_model`, `product_version`, `product_attribute`, `product_attribute_value`, `manufacturer`, `color` |
| Controller-Kurznamen `CartController`, `OrderController`, `ArticleController` | Gleicher Kurzname in `Controller\Web` und `Controller\Api\V1` (heute schon so: `WarenkorbController`, `BestellungController`, `WareController`) | Namespace trennt; bei gemeinsamem Import (Tests, Routenvergleich) Alias (`use …\Web\CartController as WebCartController`). Kein gemeinsames Interface/Basisklasse |
| Namespace `App\Order` | kein PHP-Konflikt (`Order` kein Schlüsselwort) | belassen; Entity `App\Entity\Order` |

### Zweifelsfälle (vom User freigegeben)

1. **`Ware` → `Article`** (Einzelstück). Alternativen: `Item` (kollidiert mit `CartItem`), `Listing`, `Product` (reserviert für Typ/Modell/Version).
2. **`Stammdatum` → `MasterDataItem`** statt `ReferenceData` (Story-Vorschlag), wegen Verwechslung mit `Referenz`.
3. **`Modell`/`Version` → `ProductModel`/`ProductVersion`** statt `Model`/`ModelVersion`.
4. **`Zustand` → `ArticleCondition`** statt `Condition`.
5. **`Sperre` → Reservation:** JSON-Felder `locked*` (heute schon englisch) werden zu `reserved*` (Änderung der API).
6. **Anrede-Werte** `herr`/`frau`/`divers` → `mr`/`ms`/`diverse` (API- und DB-Werte).
7. **Wire-/DB-Enum-Werte** (z. B. `sehr_gut`, `ganzzahl`, `in_bestellung`) werden englisch; API-Breaking, DB wird neu aufgesetzt (F16-Entscheidung).
8. **`Uebernahme` → `CartMerge`** (statt `Takeover`).
9. **`Bestellt` → `Completed`** (nicht `Placed`/`Ordered`).
10. **`Entscheidung` → `AddToCartVerdict`**, `Hinzufuegeergebnis` → `AddToCartResult`.
11. **Service-Namen** `OrderStarter`/`OrderCompleter`/`OrderCanceler` und `CustomerOrderFlow`/`GuestOrderFlow` (Substantiv statt Verb).
12. **Formularklassen** → `…FormData` statt `…Form`.
13. **Tabelle `orders` im Plural**, alle übrigen im Singular.
14. **Test-Methoden** (ca. 1100) als freie englische Sätze statt Einzel-Mapping.
15. **Postman-Collection und `public/`** liegen außerhalb des erfassten Umfangs (F16c prüft `postman/`).
