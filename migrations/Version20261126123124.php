<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261126123124 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'E1-F2: Tabelle customer mit Unique-Index auf email';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE customer (id UUID NOT NULL, email VARCHAR(254) NOT NULL, password VARCHAR(255) NOT NULL, salutation VARCHAR(10) NOT NULL, first_name VARCHAR(255) NOT NULL, last_name VARCHAR(255) NOT NULL, birthday DATE NOT NULL, verified BOOLEAN DEFAULT false NOT NULL, deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, pending_email VARCHAR(254) DEFAULT NULL, verification_nonce VARCHAR(32) DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_customer_email ON customer (email)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE customer');
    }
}
