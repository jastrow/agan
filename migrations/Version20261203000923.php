<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203000923 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Initial schema (English table and column names)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE article (
              id UUID NOT NULL,
              condition VARCHAR(20) NOT NULL,
              price INT NOT NULL,
              description TEXT NOT NULL,
              listed_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
              updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
              reserved_until TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              sold BOOLEAN DEFAULT false NOT NULL,
              sold_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              revision INT DEFAULT 1 NOT NULL,
              deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              product_version_id UUID NOT NULL,
              color_id UUID NOT NULL,
              reserved_by_id UUID DEFAULT NULL,
              order_id UUID DEFAULT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_article_listed_at ON article (listed_at)');
        $this->addSql('CREATE INDEX idx_article_price ON article (price)');
        $this->addSql('CREATE INDEX IDX_23A0E66D8DB782E ON article (product_version_id)');
        $this->addSql('CREATE INDEX IDX_23A0E667ADA1FB5 ON article (color_id)');
        $this->addSql('CREATE INDEX IDX_23A0E66BCDB4AF4 ON article (reserved_by_id)');
        $this->addSql('CREATE INDEX IDX_23A0E668D9F6D38 ON article (order_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE cart (
              id UUID NOT NULL,
              created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
              customer_id UUID NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_cart_customer ON cart (customer_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE cart_item (
              id UUID NOT NULL,
              price_snapshot INT NOT NULL,
              added_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
              cart_id UUID NOT NULL,
              article_id UUID NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_cart_item_article ON cart_item (article_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_cart_item_cart_article ON cart_item (cart_id, article_id)');
        $this->addSql('CREATE INDEX IDX_F0FE25271AD5CDBF ON cart_item (cart_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE color (
              id UUID NOT NULL,
              name VARCHAR(100) NOT NULL,
              deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_color_name ON color (name)');
        $this->addSql(<<<'SQL'
            CREATE TABLE customer (
              id UUID NOT NULL,
              email VARCHAR(254) NOT NULL,
              password VARCHAR(255) NOT NULL,
              salutation VARCHAR(10) NOT NULL,
              first_name VARCHAR(255) NOT NULL,
              last_name VARCHAR(255) NOT NULL,
              birthday DATE NOT NULL,
              verified BOOLEAN DEFAULT false NOT NULL,
              deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              pending_email VARCHAR(254) DEFAULT NULL,
              verification_nonce VARCHAR(32) DEFAULT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_customer_email ON customer (email)');
        $this->addSql(<<<'SQL'
            CREATE TABLE manufacturer (
              id UUID NOT NULL,
              name VARCHAR(100) NOT NULL,
              deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_manufacturer_name ON manufacturer (name)');
        $this->addSql(<<<'SQL'
            CREATE TABLE order_item (
              id UUID NOT NULL,
              price INT NOT NULL,
              cart_price INT NOT NULL,
              order_id UUID NOT NULL,
              article_id UUID NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_order_item_article ON order_item (article_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_order_item_order_article ON order_item (order_id, article_id)');
        $this->addSql('CREATE INDEX IDX_52EA1F098D9F6D38 ON order_item (order_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE orders (
              id UUID NOT NULL,
              status VARCHAR(20) NOT NULL,
              total INT NOT NULL,
              created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
              expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
              completed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              customer_id UUID DEFAULT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_orders_customer_status ON orders (customer_id, status)');
        $this->addSql('CREATE INDEX IDX_E52FFDEE9395C3F3 ON orders (customer_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE product_attribute (
              id UUID NOT NULL,
              name VARCHAR(100) NOT NULL,
              data_type VARCHAR(20) NOT NULL,
              unit VARCHAR(20) DEFAULT NULL,
              required BOOLEAN DEFAULT false NOT NULL,
              deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              product_type_id UUID NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX uniq_product_attribute_product_type_name ON product_attribute (product_type_id, name)
        SQL);
        $this->addSql('CREATE INDEX IDX_94DA597614959723 ON product_attribute (product_type_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE product_attribute_value (
              id UUID NOT NULL,
              value_text VARCHAR(255) DEFAULT NULL,
              value_integer INT DEFAULT NULL,
              article_id UUID NOT NULL,
              product_attribute_id UUID NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX uniq_product_attribute_value_article_attribute ON product_attribute_value (
              article_id, product_attribute_id
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_CCC4BE1F7294869C ON product_attribute_value (article_id)');
        $this->addSql('CREATE INDEX IDX_CCC4BE1F3B420C91 ON product_attribute_value (product_attribute_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE product_model (
              id UUID NOT NULL,
              name VARCHAR(100) NOT NULL,
              deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              manufacturer_id UUID NOT NULL,
              product_type_id UUID NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX uniq_product_model_manufacturer_product_type_name ON product_model (
              manufacturer_id, product_type_id,
              name
            )
        SQL);
        $this->addSql('CREATE INDEX IDX_76C90985A23B42D ON product_model (manufacturer_id)');
        $this->addSql('CREATE INDEX IDX_76C9098514959723 ON product_model (product_type_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE product_type (
              id UUID NOT NULL,
              name VARCHAR(100) NOT NULL,
              deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_product_type_name ON product_type (name)');
        $this->addSql(<<<'SQL'
            CREATE TABLE product_version (
              id UUID NOT NULL,
              name VARCHAR(100) NOT NULL,
              deleted_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              product_model_id UUID NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX uniq_product_version_model_name ON product_version (product_model_id, name)
        SQL);
        $this->addSql('CREATE INDEX IDX_6EC5C873B2C5DD70 ON product_version (product_model_id)');
        $this->addSql(<<<'SQL'
            CREATE TABLE refresh_tokens (
              refresh_token VARCHAR(128) NOT NULL,
              username VARCHAR(255) NOT NULL,
              valid TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
              family VARCHAR(32) DEFAULT NULL,
              family_valid TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
              id INT GENERATED BY DEFAULT AS IDENTITY NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE UNIQUE INDEX UNIQ_9BACE7E1C74F2195 ON refresh_tokens (refresh_token)');
        $this->addSql(<<<'SQL'
            CREATE TABLE reset_password_request (
              id UUID NOT NULL,
              selector VARCHAR(20) NOT NULL,
              hashed_token VARCHAR(100) NOT NULL,
              requested_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
              expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
              user_id UUID NOT NULL,
              PRIMARY KEY (id)
            )
        SQL);
        $this->addSql('CREATE INDEX idx_reset_password_request_selector ON reset_password_request (selector)');
        $this->addSql('CREATE INDEX IDX_7CE748AA76ED395 ON reset_password_request (user_id)');
        $this->addSql(<<<'SQL'
            ALTER TABLE
              article
            ADD
              CONSTRAINT FK_23A0E66D8DB782E FOREIGN KEY (product_version_id) REFERENCES product_version (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              article
            ADD
              CONSTRAINT FK_23A0E667ADA1FB5 FOREIGN KEY (color_id) REFERENCES color (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              article
            ADD
              CONSTRAINT FK_23A0E66BCDB4AF4 FOREIGN KEY (reserved_by_id) REFERENCES orders (id) ON DELETE
            SET
              NULL NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              article
            ADD
              CONSTRAINT FK_23A0E668D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              cart
            ADD
              CONSTRAINT FK_BA388B79395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              cart_item
            ADD
              CONSTRAINT FK_F0FE25271AD5CDBF FOREIGN KEY (cart_id) REFERENCES cart (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              cart_item
            ADD
              CONSTRAINT FK_F0FE25277294869C FOREIGN KEY (article_id) REFERENCES article (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              order_item
            ADD
              CONSTRAINT FK_52EA1F098D9F6D38 FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              order_item
            ADD
              CONSTRAINT FK_52EA1F097294869C FOREIGN KEY (article_id) REFERENCES article (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              orders
            ADD
              CONSTRAINT FK_E52FFDEE9395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              product_attribute
            ADD
              CONSTRAINT FK_94DA597614959723 FOREIGN KEY (product_type_id) REFERENCES product_type (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              product_attribute_value
            ADD
              CONSTRAINT FK_CCC4BE1F7294869C FOREIGN KEY (article_id) REFERENCES article (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              product_attribute_value
            ADD
              CONSTRAINT FK_CCC4BE1F3B420C91 FOREIGN KEY (product_attribute_id) REFERENCES product_attribute (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              product_model
            ADD
              CONSTRAINT FK_76C90985A23B42D FOREIGN KEY (manufacturer_id) REFERENCES manufacturer (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              product_model
            ADD
              CONSTRAINT FK_76C9098514959723 FOREIGN KEY (product_type_id) REFERENCES product_type (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              product_version
            ADD
              CONSTRAINT FK_6EC5C873B2C5DD70 FOREIGN KEY (product_model_id) REFERENCES product_model (id) NOT DEFERRABLE
        SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE
              reset_password_request
            ADD
              CONSTRAINT FK_7CE748AA76ED395 FOREIGN KEY (user_id) REFERENCES customer (id) ON DELETE CASCADE NOT DEFERRABLE
        SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE article DROP CONSTRAINT FK_23A0E66D8DB782E');
        $this->addSql('ALTER TABLE article DROP CONSTRAINT FK_23A0E667ADA1FB5');
        $this->addSql('ALTER TABLE article DROP CONSTRAINT FK_23A0E66BCDB4AF4');
        $this->addSql('ALTER TABLE article DROP CONSTRAINT FK_23A0E668D9F6D38');
        $this->addSql('ALTER TABLE cart DROP CONSTRAINT FK_BA388B79395C3F3');
        $this->addSql('ALTER TABLE cart_item DROP CONSTRAINT FK_F0FE25271AD5CDBF');
        $this->addSql('ALTER TABLE cart_item DROP CONSTRAINT FK_F0FE25277294869C');
        $this->addSql('ALTER TABLE order_item DROP CONSTRAINT FK_52EA1F098D9F6D38');
        $this->addSql('ALTER TABLE order_item DROP CONSTRAINT FK_52EA1F097294869C');
        $this->addSql('ALTER TABLE orders DROP CONSTRAINT FK_E52FFDEE9395C3F3');
        $this->addSql('ALTER TABLE product_attribute DROP CONSTRAINT FK_94DA597614959723');
        $this->addSql('ALTER TABLE product_attribute_value DROP CONSTRAINT FK_CCC4BE1F7294869C');
        $this->addSql('ALTER TABLE product_attribute_value DROP CONSTRAINT FK_CCC4BE1F3B420C91');
        $this->addSql('ALTER TABLE product_model DROP CONSTRAINT FK_76C90985A23B42D');
        $this->addSql('ALTER TABLE product_model DROP CONSTRAINT FK_76C9098514959723');
        $this->addSql('ALTER TABLE product_version DROP CONSTRAINT FK_6EC5C873B2C5DD70');
        $this->addSql('ALTER TABLE reset_password_request DROP CONSTRAINT FK_7CE748AA76ED395');
        $this->addSql('DROP TABLE article');
        $this->addSql('DROP TABLE cart');
        $this->addSql('DROP TABLE cart_item');
        $this->addSql('DROP TABLE color');
        $this->addSql('DROP TABLE customer');
        $this->addSql('DROP TABLE manufacturer');
        $this->addSql('DROP TABLE order_item');
        $this->addSql('DROP TABLE orders');
        $this->addSql('DROP TABLE product_attribute');
        $this->addSql('DROP TABLE product_attribute_value');
        $this->addSql('DROP TABLE product_model');
        $this->addSql('DROP TABLE product_type');
        $this->addSql('DROP TABLE product_version');
        $this->addSql('DROP TABLE refresh_tokens');
        $this->addSql('DROP TABLE reset_password_request');
    }
}
