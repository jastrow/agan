<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Enum backing values German → English (data only, no schema change). */
final class Version20261203000927 extends AbstractMigration
{
    private const array MAP = [
        ['article', 'condition', ['neu' => 'new', 'sehr_gut' => 'very_good', 'gut' => 'good', 'akzeptabel' => 'acceptable', 'defekt' => 'defective']],
        ['product_attribute', 'data_type', ['ganzzahl' => 'integer']],
        ['orders', 'status', ['in_bestellung' => 'in_progress', 'bestellt' => 'completed', 'abgebrochen' => 'canceled']],
        ['customer', 'salutation', ['herr' => 'mr', 'frau' => 'ms', 'divers' => 'diverse']],
    ];

    public function getDescription(): string
    {
        return 'Enum values (condition, data_type, status, salutation) German → English';
    }

    public function up(Schema $schema): void
    {
        foreach (self::MAP as [$table, $column, $values]) {
            $this->convert($table, $column, $values);
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::MAP as [$table, $column, $values]) {
            $this->convert($table, $column, array_flip($values));
        }
    }

    /**
     * @param array<string, string> $values
     */
    private function convert(string $table, string $column, array $values): void
    {
        $cases = '';
        foreach ($values as $from => $to) {
            $cases .= sprintf(" WHEN '%s' THEN '%s'", $from, $to);
        }
        $in = "'" . implode("', '", array_keys($values)) . "'";

        $this->addSql(sprintf(
            'UPDATE %1$s SET %2$s = CASE %2$s%3$s END WHERE %2$s IN (%4$s)',
            $table,
            '"' . $column . '"',
            $cases,
            $in,
        ));
    }
}
