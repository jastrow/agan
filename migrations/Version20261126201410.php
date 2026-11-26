<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261126201410 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'E1-F5a: Waren-Stammdaten';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE eigenschaft (id UUID NOT NULL, name VARCHAR(100) NOT NULL, datentyp VARCHAR(20) NOT NULL, einheit VARCHAR(20) DEFAULT NULL, pflicht BOOLEAN DEFAULT false NOT NULL, geloescht_am TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, warentyp_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_eigenschaft_warentyp_name ON eigenschaft (warentyp_id, name)');
        $this->addSql('CREATE INDEX IDX_9C1AA42B89229A31 ON eigenschaft (warentyp_id)');
        $this->addSql('CREATE TABLE farbe (id UUID NOT NULL, name VARCHAR(100) NOT NULL, geloescht_am TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_farbe_name ON farbe (name)');
        $this->addSql('CREATE TABLE hersteller (id UUID NOT NULL, name VARCHAR(100) NOT NULL, geloescht_am TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_hersteller_name ON hersteller (name)');
        $this->addSql('CREATE TABLE modell (id UUID NOT NULL, name VARCHAR(100) NOT NULL, geloescht_am TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, hersteller_id UUID NOT NULL, warentyp_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_modell_hersteller_warentyp_name ON modell (hersteller_id, warentyp_id, name)');
        $this->addSql('CREATE INDEX IDX_69DE3DFC5FC5D8BE ON modell (hersteller_id)');
        $this->addSql('CREATE INDEX IDX_69DE3DFC89229A31 ON modell (warentyp_id)');
        $this->addSql('CREATE TABLE version (id UUID NOT NULL, name VARCHAR(100) NOT NULL, geloescht_am TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, modell_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_version_modell_name ON version (modell_id, name)');
        $this->addSql('CREATE INDEX IDX_BF1CD3C3D11CF880 ON version (modell_id)');
        $this->addSql('CREATE TABLE warentyp (id UUID NOT NULL, name VARCHAR(100) NOT NULL, geloescht_am TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_warentyp_name ON warentyp (name)');
        $this->addSql('ALTER TABLE eigenschaft ADD CONSTRAINT FK_9C1AA42B89229A31 FOREIGN KEY (warentyp_id) REFERENCES warentyp (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE modell ADD CONSTRAINT FK_69DE3DFC5FC5D8BE FOREIGN KEY (hersteller_id) REFERENCES hersteller (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE modell ADD CONSTRAINT FK_69DE3DFC89229A31 FOREIGN KEY (warentyp_id) REFERENCES warentyp (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE version ADD CONSTRAINT FK_BF1CD3C3D11CF880 FOREIGN KEY (modell_id) REFERENCES modell (id) NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE eigenschaft DROP CONSTRAINT FK_9C1AA42B89229A31');
        $this->addSql('ALTER TABLE modell DROP CONSTRAINT FK_69DE3DFC5FC5D8BE');
        $this->addSql('ALTER TABLE modell DROP CONSTRAINT FK_69DE3DFC89229A31');
        $this->addSql('ALTER TABLE version DROP CONSTRAINT FK_BF1CD3C3D11CF880');
        $this->addSql('DROP TABLE eigenschaft');
        $this->addSql('DROP TABLE farbe');
        $this->addSql('DROP TABLE hersteller');
        $this->addSql('DROP TABLE modell');
        $this->addSql('DROP TABLE version');
        $this->addSql('DROP TABLE warentyp');
    }
}
