<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128104808 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'E1-F9: Bestellung, Sperre an Ware';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE bestellposition (id UUID NOT NULL, preis INT NOT NULL, warenkorb_preis INT NOT NULL, bestellung_id UUID NOT NULL, ware_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_bestellposition_ware ON bestellposition (ware_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_bestellposition_bestellung_ware ON bestellposition (bestellung_id, ware_id)');
        $this->addSql('CREATE INDEX IDX_66662BB8D6F2F2D7 ON bestellposition (bestellung_id)');
        $this->addSql('CREATE TABLE bestellung (id UUID NOT NULL, status VARCHAR(20) NOT NULL, summe INT NOT NULL, erstellt_am TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, laeuft_ab_am TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL, abgeschlossen_am TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, customer_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_bestellung_customer_status ON bestellung (customer_id, status)');
        $this->addSql('CREATE INDEX IDX_150D4EEC9395C3F3 ON bestellung (customer_id)');
        $this->addSql('ALTER TABLE bestellposition ADD CONSTRAINT FK_66662BB8D6F2F2D7 FOREIGN KEY (bestellung_id) REFERENCES bestellung (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE bestellposition ADD CONSTRAINT FK_66662BB861E14598 FOREIGN KEY (ware_id) REFERENCES ware (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE bestellung ADD CONSTRAINT FK_150D4EEC9395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id) NOT DEFERRABLE');

        // Altdaten: Es gibt nur Fixture-/Testbestand, keinen Produktivbestand. Verkaufte Waren haben keine
        // Bestellung und werden daher zurückgesetzt; kaeufer_id wird verworfen. Sperren (locked) entfallen mit dem Drop.
        $this->addSql('UPDATE ware SET verkauft = false, verkauft_am = NULL, kaeufer_id = NULL, revision = revision + 1 WHERE verkauft = true OR kaeufer_id IS NOT NULL');

        $this->addSql('ALTER TABLE ware DROP CONSTRAINT fk_be68688d7087330a');
        $this->addSql('DROP INDEX idx_be68688d7087330a');
        $this->addSql('ALTER TABLE ware DROP kaeufer_id');
        $this->addSql('ALTER TABLE ware DROP locked');
        $this->addSql('ALTER TABLE ware ADD locked_until TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE ware ADD locked_by UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE ware ADD bestellung_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE ware ADD CONSTRAINT FK_BE68688D719C4CB1 FOREIGN KEY (locked_by) REFERENCES bestellung (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE ware ADD CONSTRAINT FK_BE68688DD6F2F2D7 FOREIGN KEY (bestellung_id) REFERENCES bestellung (id) NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_BE68688D719C4CB1 ON ware (locked_by)');
        $this->addSql('CREATE INDEX IDX_BE68688DD6F2F2D7 ON ware (bestellung_id)');
    }

    public function down(Schema $schema): void
    {
        // Stellt nur die Struktur wieder her; Daten (Bestellungen, Sperren, Käufer) sind nicht wiederherstellbar.
        $this->addSql('ALTER TABLE ware DROP CONSTRAINT FK_BE68688D719C4CB1');
        $this->addSql('ALTER TABLE ware DROP CONSTRAINT FK_BE68688DD6F2F2D7');
        $this->addSql('DROP INDEX IDX_BE68688D719C4CB1');
        $this->addSql('DROP INDEX IDX_BE68688DD6F2F2D7');
        $this->addSql('ALTER TABLE ware DROP locked_until');
        $this->addSql('ALTER TABLE ware DROP locked_by');
        $this->addSql('ALTER TABLE ware DROP bestellung_id');
        $this->addSql('ALTER TABLE ware ADD locked BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE ware ADD kaeufer_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE ware ADD CONSTRAINT fk_be68688d7087330a FOREIGN KEY (kaeufer_id) REFERENCES customer (id) NOT DEFERRABLE INITIALLY IMMEDIATE');
        $this->addSql('CREATE INDEX idx_be68688d7087330a ON ware (kaeufer_id)');
        $this->addSql('ALTER TABLE bestellposition DROP CONSTRAINT FK_66662BB8D6F2F2D7');
        $this->addSql('ALTER TABLE bestellposition DROP CONSTRAINT FK_66662BB861E14598');
        $this->addSql('ALTER TABLE bestellung DROP CONSTRAINT FK_150D4EEC9395C3F3');
        $this->addSql('DROP TABLE bestellposition');
        $this->addSql('DROP TABLE bestellung');
    }
}
