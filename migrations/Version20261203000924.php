<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Demo data: a few smartphones (master data + articles) for local development.
 *
 * - Idempotent: master data via ON CONFLICT DO NOTHING, references by name (existing master data is reused).
 * - Skipped in the test environment so that tests start with empty tables.
 */
final class Version20261203000924 extends AbstractMigration
{
    private const string PRODUCT_TYPE = 'Smartphone';
    private const string ATTRIBUTE_STORAGE = 'Speicher';
    private const string TIMESTAMP = '2026-11-29 16:00:00';

    /** @var array<string, string> Name => ID */
    private const array MANUFACTURERS = [
        'Apple' => '019ad000-0000-7000-8000-000000000101',
        'Samsung' => '019ad000-0000-7000-8000-000000000102',
        'Google' => '019ad000-0000-7000-8000-000000000103',
        'Xiaomi' => '019ad000-0000-7000-8000-000000000104',
        'Fairphone' => '019ad000-0000-7000-8000-000000000105',
    ];

    /** @var list<array{string, string, string}> ID, manufacturer, model */
    private const array MODELS = [
        ['019ad000-0000-7000-8000-000000000201', 'Apple', 'iPhone'],
        ['019ad000-0000-7000-8000-000000000202', 'Samsung', 'Galaxy S'],
        ['019ad000-0000-7000-8000-000000000203', 'Samsung', 'Galaxy A'],
        ['019ad000-0000-7000-8000-000000000204', 'Google', 'Pixel'],
        ['019ad000-0000-7000-8000-000000000205', 'Xiaomi', 'Redmi Note'],
        ['019ad000-0000-7000-8000-000000000206', 'Fairphone', 'Fairphone'],
    ];

    /** @var list<array{string, string, string, string}> ID, manufacturer, model, version */
    private const array VERSIONS = [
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
    private const array COLORS = [
        'Obsidian' => '019ad000-0000-7000-8000-000000000401',
        'Schwarz' => '019ad000-0000-7000-8000-000000000402',
        'Weiß' => '019ad000-0000-7000-8000-000000000403',
        'Blau' => '019ad000-0000-7000-8000-000000000404',
        'Titan Natur' => '019ad000-0000-7000-8000-000000000405',
        'Grün' => '019ad000-0000-7000-8000-000000000406',
    ];

    /**
     * @var list<array{string, string, string, string, string, string, int, int, string}>
     *      article ID, attribute value ID, manufacturer, model, version, color, storage (GB), price (cents), condition
     */
    private const array ARTICLES = [
        ['019ad000-0000-7000-8000-000000000501', '019ad000-0000-7000-8000-000000000601', 'Apple', 'iPhone', '14', 'Blau', 128, 52900, 'very_good'],
        ['019ad000-0000-7000-8000-000000000502', '019ad000-0000-7000-8000-000000000602', 'Apple', 'iPhone', '15 Pro', 'Titan Natur', 256, 89900, 'new'],
        ['019ad000-0000-7000-8000-000000000503', '019ad000-0000-7000-8000-000000000603', 'Apple', 'iPhone', '15 Pro', 'Schwarz', 128, 79900, 'good'],
        ['019ad000-0000-7000-8000-000000000504', '019ad000-0000-7000-8000-000000000604', 'Apple', 'iPhone', '13 pro max', 'Weiß', 128, 49900, 'acceptable'],
        ['019ad000-0000-7000-8000-000000000505', '019ad000-0000-7000-8000-000000000605', 'Samsung', 'Galaxy S', 'S23', 'Schwarz', 128, 44900, 'very_good'],
        ['019ad000-0000-7000-8000-000000000506', '019ad000-0000-7000-8000-000000000606', 'Samsung', 'Galaxy S', 'S24 Ultra', 'Titan Natur', 512, 99900, 'new'],
        ['019ad000-0000-7000-8000-000000000507', '019ad000-0000-7000-8000-000000000607', 'Samsung', 'Galaxy A', 'A54', 'Grün', 128, 22900, 'good'],
        ['019ad000-0000-7000-8000-000000000508', '019ad000-0000-7000-8000-000000000608', 'Google', 'Pixel', '8', 'Obsidian', 128, 39900, 'very_good'],
        ['019ad000-0000-7000-8000-000000000509', '019ad000-0000-7000-8000-000000000609', 'Google', 'Pixel', '8 Pro', 'Blau', 256, 59900, 'good'],
        ['019ad000-0000-7000-8000-000000000510', '019ad000-0000-7000-8000-000000000610', 'Xiaomi', 'Redmi Note', '13 Pro', 'Schwarz', 256, 24900, 'new'],
        ['019ad000-0000-7000-8000-000000000511', '019ad000-0000-7000-8000-000000000611', 'Fairphone', 'Fairphone', '5', 'Grün', 256, 41900, 'very_good'],
        ['019ad000-0000-7000-8000-000000000512', '019ad000-0000-7000-8000-000000000612', 'Samsung', 'Galaxy A', 'A54', 'Weiß', 128, 9900, 'defective'],
    ];

    private const string PRODUCT_TYPE_ID = '019ad000-0000-7000-8000-000000000001';
    private const string ATTRIBUTE_ID = '019ad000-0000-7000-8000-000000000002';

    private const string MODEL_ID_SQL = '(SELECT m.id FROM product_model m JOIN manufacturer h ON h.id = m.manufacturer_id'
        . ' JOIN product_type t ON t.id = m.product_type_id WHERE t.name = ? AND h.name = ? AND m.name = ?)';

    public function getDescription(): string
    {
        return 'Demo data: smartphones (dev only, not in the test environment)';
    }

    public function up(Schema $schema): void
    {
        if ($this->isTestEnvironment()) {
            $this->write('Demo-Daten in der Testumgebung übersprungen.');

            return;
        }

        $this->addSql(
            'INSERT INTO product_type (id, name) VALUES (?, ?) ON CONFLICT DO NOTHING',
            [self::PRODUCT_TYPE_ID, self::PRODUCT_TYPE],
        );
        $this->addSql(
            'INSERT INTO product_attribute (id, name, data_type, unit, required, product_type_id)'
            . ' SELECT ?, ?, ?, ?, true, t.id FROM product_type t WHERE t.name = ? ON CONFLICT DO NOTHING',
            [self::ATTRIBUTE_ID, self::ATTRIBUTE_STORAGE, 'integer', 'GB', self::PRODUCT_TYPE],
        );

        foreach (self::MANUFACTURERS as $name => $id) {
            $this->addSql('INSERT INTO manufacturer (id, name) VALUES (?, ?) ON CONFLICT DO NOTHING', [$id, $name]);
        }

        foreach (self::MODELS as [$id, $manufacturer, $model]) {
            $this->addSql(
                'INSERT INTO product_model (id, name, manufacturer_id, product_type_id)'
                . ' SELECT ?, ?, h.id, t.id FROM manufacturer h, product_type t WHERE h.name = ? AND t.name = ?'
                . ' ON CONFLICT DO NOTHING',
                [$id, $model, $manufacturer, self::PRODUCT_TYPE],
            );
        }

        foreach (self::VERSIONS as [$id, $manufacturer, $model, $version]) {
            $this->addSql(
                'INSERT INTO product_version (id, name, product_model_id) VALUES (?, ?, ' . self::MODEL_ID_SQL . ')'
                . ' ON CONFLICT DO NOTHING',
                [$id, $version, self::PRODUCT_TYPE, $manufacturer, $model],
            );
        }

        foreach (self::COLORS as $name => $id) {
            $this->addSql('INSERT INTO color (id, name) VALUES (?, ?) ON CONFLICT DO NOTHING', [$id, $name]);
        }

        foreach (self::ARTICLES as [$articleId, $valueId, $manufacturer, $model, $version, $color, $storage, $price, $condition]) {
            $this->addSql(
                'INSERT INTO article (id, condition, price, description, listed_at, updated_at, sold, revision, product_version_id, color_id)'
                . ' SELECT ?, ?, ?, ?, ?, ?, false, 1, v.id, f.id FROM product_version v, color f'
                . ' WHERE v.product_model_id = ' . self::MODEL_ID_SQL . ' AND v.name = ? AND f.name = ?'
                . ' ON CONFLICT DO NOTHING',
                [
                    $articleId, $condition, $price,
                    sprintf('%s %s %s, %d GB, %s. Demo-Gerät.', $manufacturer, $model, $version, $storage, $color),
                    self::TIMESTAMP, self::TIMESTAMP,
                    self::PRODUCT_TYPE, $manufacturer, $model, $version, $color,
                ],
            );
            $this->addSql(
                'INSERT INTO product_attribute_value (id, value_integer, article_id, product_attribute_id)'
                . ' SELECT ?, ?, a.id, e.id FROM article a, product_attribute e JOIN product_type t ON t.id = e.product_type_id'
                . ' WHERE a.id = ? AND e.name = ? AND t.name = ? ON CONFLICT DO NOTHING',
                [$valueId, $storage, $articleId, self::ATTRIBUTE_STORAGE, self::PRODUCT_TYPE],
            );
        }
    }

    public function down(Schema $schema): void
    {
        if ($this->isTestEnvironment()) {
            return;
        }

        // Only rows created by this migration (fixed IDs); articles used in a cart or order are kept.
        $this->addSql(
            'DELETE FROM article a WHERE a.id IN (?) AND NOT EXISTS (SELECT 1 FROM cart_item p WHERE p.article_id = a.id)'
            . ' AND NOT EXISTS (SELECT 1 FROM order_item b WHERE b.article_id = a.id)',
            [array_column(self::ARTICLES, 0)],
            [ArrayParameterType::STRING],
        );
        $this->deleteUnused('color', array_values(self::COLORS), 'SELECT 1 FROM article x WHERE x.color_id = t.id');
        $this->deleteUnused('product_version', array_column(self::VERSIONS, 0), 'SELECT 1 FROM article x WHERE x.product_version_id = t.id');
        $this->deleteUnused('product_model', array_column(self::MODELS, 0), 'SELECT 1 FROM product_version x WHERE x.product_model_id = t.id');
        $this->deleteUnused('manufacturer', array_values(self::MANUFACTURERS), 'SELECT 1 FROM product_model x WHERE x.manufacturer_id = t.id');
        $this->deleteUnused('product_attribute', [self::ATTRIBUTE_ID], 'SELECT 1 FROM product_attribute_value x WHERE x.product_attribute_id = t.id');
        $this->deleteUnused('product_type', [self::PRODUCT_TYPE_ID], 'SELECT 1 FROM product_model x WHERE x.product_type_id = t.id UNION ALL SELECT 1 FROM product_attribute y WHERE y.product_type_id = t.id');
    }

    /** @param list<string> $ids */
    private function deleteUnused(string $table, array $ids, string $usage): void
    {
        $this->addSql(
            sprintf('DELETE FROM %s t WHERE t.id IN (?) AND NOT EXISTS (%s)', $table, $usage),
            [$ids],
            [ArrayParameterType::STRING],
        );
    }

    private function isTestEnvironment(): bool
    {
        return ($_SERVER['APP_ENV'] ?? $_ENV['APP_ENV'] ?? null) === 'test';
    }
}
