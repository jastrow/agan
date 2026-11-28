<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128084456 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'E1-F8: Warenkorb und Warenkorbposition';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE warenkorb (id UUID NOT NULL, angelegt_am TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, customer_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_warenkorb_customer ON warenkorb (customer_id)');
        $this->addSql('CREATE TABLE warenkorbposition (id UUID NOT NULL, preis_snapshot INT NOT NULL, hinzugefuegt_am TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, warenkorb_id UUID NOT NULL, ware_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_warenkorbposition_ware ON warenkorbposition (ware_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_warenkorbposition_warenkorb_ware ON warenkorbposition (warenkorb_id, ware_id)');
        $this->addSql('CREATE INDEX IDX_719A6EE7605AF1BE ON warenkorbposition (warenkorb_id)');
        $this->addSql('ALTER TABLE warenkorb ADD CONSTRAINT FK_7A5F6B4F9395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE warenkorbposition ADD CONSTRAINT FK_719A6EE7605AF1BE FOREIGN KEY (warenkorb_id) REFERENCES warenkorb (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE warenkorbposition ADD CONSTRAINT FK_719A6EE761E14598 FOREIGN KEY (ware_id) REFERENCES ware (id) NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE warenkorb DROP CONSTRAINT FK_7A5F6B4F9395C3F3');
        $this->addSql('ALTER TABLE warenkorbposition DROP CONSTRAINT FK_719A6EE7605AF1BE');
        $this->addSql('ALTER TABLE warenkorbposition DROP CONSTRAINT FK_719A6EE761E14598');
        $this->addSql('DROP TABLE warenkorb');
        $this->addSql('DROP TABLE warenkorbposition');
    }
}
