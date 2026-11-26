<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261126201808 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'E1-F5a: Ware und Eigenschaftswert';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE eigenschaftswert (id UUID NOT NULL, wert_text VARCHAR(255) DEFAULT NULL, wert_ganzzahl INT DEFAULT NULL, ware_id UUID NOT NULL, eigenschaft_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_eigenschaftswert_ware_eigenschaft ON eigenschaftswert (ware_id, eigenschaft_id)');
        $this->addSql('CREATE INDEX IDX_3298214A61E14598 ON eigenschaftswert (ware_id)');
        $this->addSql('CREATE INDEX IDX_3298214A6550EC3A ON eigenschaftswert (eigenschaft_id)');
        $this->addSql('CREATE TABLE ware (id UUID NOT NULL, zustand VARCHAR(20) NOT NULL, preis INT NOT NULL, beschreibung TEXT NOT NULL, eingestellt_am TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, geaendert_am TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, locked BOOLEAN DEFAULT false NOT NULL, verkauft BOOLEAN DEFAULT false NOT NULL, verkauft_am TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, revision INT DEFAULT 1 NOT NULL, geloescht_am TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, version_id UUID NOT NULL, farbe_id UUID NOT NULL, kaeufer_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_ware_eingestellt_am ON ware (eingestellt_am)');
        $this->addSql('CREATE INDEX idx_ware_preis ON ware (preis)');
        $this->addSql('CREATE INDEX IDX_BE68688D4BBC2705 ON ware (version_id)');
        $this->addSql('CREATE INDEX IDX_BE68688D6E87A2F0 ON ware (farbe_id)');
        $this->addSql('CREATE INDEX IDX_BE68688D7087330A ON ware (kaeufer_id)');
        $this->addSql('ALTER TABLE eigenschaftswert ADD CONSTRAINT FK_3298214A61E14598 FOREIGN KEY (ware_id) REFERENCES ware (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE eigenschaftswert ADD CONSTRAINT FK_3298214A6550EC3A FOREIGN KEY (eigenschaft_id) REFERENCES eigenschaft (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE ware ADD CONSTRAINT FK_BE68688D4BBC2705 FOREIGN KEY (version_id) REFERENCES version (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE ware ADD CONSTRAINT FK_BE68688D6E87A2F0 FOREIGN KEY (farbe_id) REFERENCES farbe (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE ware ADD CONSTRAINT FK_BE68688D7087330A FOREIGN KEY (kaeufer_id) REFERENCES customer (id) NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE eigenschaftswert DROP CONSTRAINT FK_3298214A61E14598');
        $this->addSql('ALTER TABLE eigenschaftswert DROP CONSTRAINT FK_3298214A6550EC3A');
        $this->addSql('ALTER TABLE ware DROP CONSTRAINT FK_BE68688D4BBC2705');
        $this->addSql('ALTER TABLE ware DROP CONSTRAINT FK_BE68688D6E87A2F0');
        $this->addSql('ALTER TABLE ware DROP CONSTRAINT FK_BE68688D7087330A');
        $this->addSql('DROP TABLE eigenschaftswert');
        $this->addSql('DROP TABLE ware');
    }
}
