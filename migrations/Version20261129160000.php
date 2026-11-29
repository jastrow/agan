<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Demo-Daten: einige Smartphones (Stammdaten + Waren) für die lokale Entwicklung.
 *
 * - Idempotent: Stammdaten per ON CONFLICT DO NOTHING, Bezüge per Name (vorhandene Stammdaten werden mitgenutzt).
 * - In der Testumgebung übersprungen, damit Tests mit leeren Tabellen starten.
 */
final class Version20261129160000 extends AbstractMigration
{
    private const string WARENTYP = 'Smartphone';
    private const string EIGENSCHAFT_SPEICHER = 'Speicher';
    private const string ZEITPUNKT = '2026-11-29 16:00:00';

    /** @var array<string, string> Name => ID */
    private const array HERSTELLER = [
        'Apple' => '019ad000-0000-7000-8000-000000000101',
        'Samsung' => '019ad000-0000-7000-8000-000000000102',
        'Google' => '019ad000-0000-7000-8000-000000000103',
        'Xiaomi' => '019ad000-0000-7000-8000-000000000104',
        'Fairphone' => '019ad000-0000-7000-8000-000000000105',
    ];

    /** @var list<array{string, string, string}> ID, Hersteller, Modell */
    private const array MODELLE = [
        ['019ad000-0000-7000-8000-000000000201', 'Apple', 'iPhone'],
        ['019ad000-0000-7000-8000-000000000202', 'Samsung', 'Galaxy S'],
        ['019ad000-0000-7000-8000-000000000203', 'Samsung', 'Galaxy A'],
        ['019ad000-0000-7000-8000-000000000204', 'Google', 'Pixel'],
        ['019ad000-0000-7000-8000-000000000205', 'Xiaomi', 'Redmi Note'],
        ['019ad000-0000-7000-8000-000000000206', 'Fairphone', 'Fairphone'],
    ];

    /** @var list<array{string, string, string, string}> ID, Hersteller, Modell, Version */
    private const array VERSIONEN = [
        ['019ad000-0000-7000-8000-000000000301', 'Apple', 'iPhone', '13 pro max'],
        ['019ad000-0000-7000-8000-000000000302', 'Apple', 'iPhone', '14'],
        ['019ad000-0000-7000-8000-000000000303', 'Apple', 'iPhone', '15 Pro'],
        ['019ad000-0000-7000-8000-000000000304', 'Samsung', 'Galaxy S', 'S23'],
        ['019ad000-0000-7000-8000-000000000305', 'Samsung', 'Galaxy S', 'S24 Ultra'],
        ['019ad000-0000-7000-8000-000000000306', 'Samsung', 'Galaxy A', 'A54'],
        ['019ad000-0000-7000-8000-000000000307', 'Google', 'Pixel', '8'],
        ['019ad000-0000-7000-8000-000000000308', 'Google', 'Pixel', '8 Pro'],
        ['019ad000-0000-7000-8000-000000000309', 'Xiaomi', 'Redmi Note', '13 Pro'],
        ['019ad000-0000-7000-8000-000000000310', 'Fairphone', 'Fairphone', '5'],
    ];

    /** @var array<string, string> Name => ID */
    private const array FARBEN = [
        'Obsidian' => '019ad000-0000-7000-8000-000000000401',
        'Schwarz' => '019ad000-0000-7000-8000-000000000402',
        'Weiß' => '019ad000-0000-7000-8000-000000000403',
        'Blau' => '019ad000-0000-7000-8000-000000000404',
        'Titan Natur' => '019ad000-0000-7000-8000-000000000405',
        'Grün' => '019ad000-0000-7000-8000-000000000406',
    ];

    /**
     * @var list<array{string, string, string, string, string, string, int, int, string}>
     *      Waren-ID, Eigenschaftswert-ID, Hersteller, Modell, Version, Farbe, Speicher (GB), Preis (Cent), Zustand
     */
    private const array WAREN = [
        ['019ad000-0000-7000-8000-000000000501', '019ad000-0000-7000-8000-000000000601', 'Apple', 'iPhone', '14', 'Blau', 128, 52900, 'sehr_gut'],
        ['019ad000-0000-7000-8000-000000000502', '019ad000-0000-7000-8000-000000000602', 'Apple', 'iPhone', '15 Pro', 'Titan Natur', 256, 89900, 'neu'],
        ['019ad000-0000-7000-8000-000000000503', '019ad000-0000-7000-8000-000000000603', 'Apple', 'iPhone', '15 Pro', 'Schwarz', 128, 79900, 'gut'],
        ['019ad000-0000-7000-8000-000000000504', '019ad000-0000-7000-8000-000000000604', 'Apple', 'iPhone', '13 pro max', 'Weiß', 128, 49900, 'akzeptabel'],
        ['019ad000-0000-7000-8000-000000000505', '019ad000-0000-7000-8000-000000000605', 'Samsung', 'Galaxy S', 'S23', 'Schwarz', 128, 44900, 'sehr_gut'],
        ['019ad000-0000-7000-8000-000000000506', '019ad000-0000-7000-8000-000000000606', 'Samsung', 'Galaxy S', 'S24 Ultra', 'Titan Natur', 512, 99900, 'neu'],
        ['019ad000-0000-7000-8000-000000000507', '019ad000-0000-7000-8000-000000000607', 'Samsung', 'Galaxy A', 'A54', 'Grün', 128, 22900, 'gut'],
        ['019ad000-0000-7000-8000-000000000508', '019ad000-0000-7000-8000-000000000608', 'Google', 'Pixel', '8', 'Obsidian', 128, 39900, 'sehr_gut'],
        ['019ad000-0000-7000-8000-000000000509', '019ad000-0000-7000-8000-000000000609', 'Google', 'Pixel', '8 Pro', 'Blau', 256, 59900, 'gut'],
        ['019ad000-0000-7000-8000-000000000510', '019ad000-0000-7000-8000-000000000610', 'Xiaomi', 'Redmi Note', '13 Pro', 'Schwarz', 256, 24900, 'neu'],
        ['019ad000-0000-7000-8000-000000000511', '019ad000-0000-7000-8000-000000000611', 'Fairphone', 'Fairphone', '5', 'Grün', 256, 41900, 'sehr_gut'],
        ['019ad000-0000-7000-8000-000000000512', '019ad000-0000-7000-8000-000000000612', 'Samsung', 'Galaxy A', 'A54', 'Weiß', 128, 9900, 'defekt'],
    ];

    private const string WARENTYP_ID = '019ad000-0000-7000-8000-000000000001';
    private const string EIGENSCHAFT_ID = '019ad000-0000-7000-8000-000000000002';

    private const string MODELL_ID_SQL = '(SELECT m.id FROM modell m JOIN hersteller h ON h.id = m.hersteller_id'
        . ' JOIN warentyp t ON t.id = m.warentyp_id WHERE t.name = ? AND h.name = ? AND m.name = ?)';

    public function getDescription(): string
    {
        return 'Demo-Daten: Smartphones (nur Dev, nicht in der Testumgebung)';
    }

    public function up(Schema $schema): void
    {
        if ($this->istTestumgebung()) {
            $this->write('Demo-Daten in der Testumgebung übersprungen.');

            return;
        }

        $this->addSql(
            'INSERT INTO warentyp (id, name) VALUES (?, ?) ON CONFLICT DO NOTHING',
            [self::WARENTYP_ID, self::WARENTYP],
        );
        $this->addSql(
            'INSERT INTO eigenschaft (id, name, datentyp, einheit, pflicht, warentyp_id)'
            . ' SELECT ?, ?, ?, ?, true, t.id FROM warentyp t WHERE t.name = ? ON CONFLICT DO NOTHING',
            [self::EIGENSCHAFT_ID, self::EIGENSCHAFT_SPEICHER, 'ganzzahl', 'GB', self::WARENTYP],
        );

        foreach (self::HERSTELLER as $name => $id) {
            $this->addSql('INSERT INTO hersteller (id, name) VALUES (?, ?) ON CONFLICT DO NOTHING', [$id, $name]);
        }

        foreach (self::MODELLE as [$id, $hersteller, $modell]) {
            $this->addSql(
                'INSERT INTO modell (id, name, hersteller_id, warentyp_id)'
                . ' SELECT ?, ?, h.id, t.id FROM hersteller h, warentyp t WHERE h.name = ? AND t.name = ?'
                . ' ON CONFLICT DO NOTHING',
                [$id, $modell, $hersteller, self::WARENTYP],
            );
        }

        foreach (self::VERSIONEN as [$id, $hersteller, $modell, $version]) {
            $this->addSql(
                'INSERT INTO version (id, name, modell_id) VALUES (?, ?, ' . self::MODELL_ID_SQL . ')'
                . ' ON CONFLICT DO NOTHING',
                [$id, $version, self::WARENTYP, $hersteller, $modell],
            );
        }

        foreach (self::FARBEN as $name => $id) {
            $this->addSql('INSERT INTO farbe (id, name) VALUES (?, ?) ON CONFLICT DO NOTHING', [$id, $name]);
        }

        foreach (self::WAREN as [$wareId, $wertId, $hersteller, $modell, $version, $farbe, $speicher, $preis, $zustand]) {
            $this->addSql(
                'INSERT INTO ware (id, zustand, preis, beschreibung, eingestellt_am, geaendert_am, verkauft, revision, version_id, farbe_id)'
                . ' SELECT ?, ?, ?, ?, ?, ?, false, 1, v.id, f.id FROM version v, farbe f'
                . ' WHERE v.modell_id = ' . self::MODELL_ID_SQL . ' AND v.name = ? AND f.name = ?'
                . ' ON CONFLICT DO NOTHING',
                [
                    $wareId, $zustand, $preis,
                    sprintf('%s %s %s, %d GB, %s. Demo-Gerät.', $hersteller, $modell, $version, $speicher, $farbe),
                    self::ZEITPUNKT, self::ZEITPUNKT,
                    self::WARENTYP, $hersteller, $modell, $version, $farbe,
                ],
            );
            $this->addSql(
                'INSERT INTO eigenschaftswert (id, wert_ganzzahl, ware_id, eigenschaft_id)'
                . ' SELECT ?, ?, w.id, e.id FROM ware w, eigenschaft e JOIN warentyp t ON t.id = e.warentyp_id'
                . ' WHERE w.id = ? AND e.name = ? AND t.name = ? ON CONFLICT DO NOTHING',
                [$wertId, $speicher, $wareId, self::EIGENSCHAFT_SPEICHER, self::WARENTYP],
            );
        }
    }

    public function down(Schema $schema): void
    {
        if ($this->istTestumgebung()) {
            return;
        }

        // Nur von dieser Migration angelegte Zeilen (feste IDs); in Warenkorb/Bestellung genutzte Waren bleiben.
        $this->addSql(
            'DELETE FROM ware w WHERE w.id IN (?) AND NOT EXISTS (SELECT 1 FROM warenkorbposition p WHERE p.ware_id = w.id)'
            . ' AND NOT EXISTS (SELECT 1 FROM bestellposition b WHERE b.ware_id = w.id)',
            [array_column(self::WAREN, 0)],
            [ArrayParameterType::STRING],
        );
        $this->loescheUnbenutzte('farbe', array_values(self::FARBEN), 'SELECT 1 FROM ware x WHERE x.farbe_id = t.id');
        $this->loescheUnbenutzte('version', array_column(self::VERSIONEN, 0), 'SELECT 1 FROM ware x WHERE x.version_id = t.id');
        $this->loescheUnbenutzte('modell', array_column(self::MODELLE, 0), 'SELECT 1 FROM version x WHERE x.modell_id = t.id');
        $this->loescheUnbenutzte('hersteller', array_values(self::HERSTELLER), 'SELECT 1 FROM modell x WHERE x.hersteller_id = t.id');
        $this->loescheUnbenutzte('eigenschaft', [self::EIGENSCHAFT_ID], 'SELECT 1 FROM eigenschaftswert x WHERE x.eigenschaft_id = t.id');
        $this->loescheUnbenutzte('warentyp', [self::WARENTYP_ID], 'SELECT 1 FROM modell x WHERE x.warentyp_id = t.id UNION ALL SELECT 1 FROM eigenschaft y WHERE y.warentyp_id = t.id');
    }

    /** @param list<string> $ids */
    private function loescheUnbenutzte(string $tabelle, array $ids, string $verwendung): void
    {
        $this->addSql(
            sprintf('DELETE FROM %s t WHERE t.id IN (?) AND NOT EXISTS (%s)', $tabelle, $verwendung),
            [$ids],
            [ArrayParameterType::STRING],
        );
    }

    private function istTestumgebung(): bool
    {
        return ($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? null) === 'test';
    }
}
