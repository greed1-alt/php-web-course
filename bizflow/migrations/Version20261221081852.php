<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261221081852 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, password VARCHAR(255) NOT NULL, roles JSON NOT NULL, full_name VARCHAR(100) NOT NULL, active TINYINT NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_user_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE customer (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(100) NOT NULL, email VARCHAR(180) NOT NULL, phone VARCHAR(20) DEFAULT NULL, company VARCHAR(150) DEFAULT NULL, comment VARCHAR(1000) DEFAULT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_customer_email (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE media (id INT AUTO_INCREMENT NOT NULL, storage_key VARCHAR(100) NOT NULL, original_name VARCHAR(255) NOT NULL, mime_type VARCHAR(50) NOT NULL, size INT NOT NULL, checksum VARCHAR(64) NOT NULL, width INT NOT NULL, height INT NOT NULL, created_at DATETIME NOT NULL, uploaded_by_id INT DEFAULT NULL, product_id INT NOT NULL, INDEX idx_media_checksum (checksum), UNIQUE INDEX uniq_media_storage_key (storage_key), INDEX IDX_6A2CA10CA2B28FE8 (uploaded_by_id), INDEX IDX_6A2CA10C4584665A (product_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE order_item (id INT AUTO_INCREMENT NOT NULL, quantity INT NOT NULL, unit_price_cents INT NOT NULL, unit_cost_cents INT DEFAULT 0 NOT NULL, order_id INT NOT NULL, product_id INT NOT NULL, INDEX IDX_52EA1F098D9F6D38 (order_id), INDEX IDX_52EA1F094584665A (product_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE order_status_change (id INT AUTO_INCREMENT NOT NULL, from_status VARCHAR(20) NOT NULL, to_status VARCHAR(20) NOT NULL, changed_at DATETIME NOT NULL, order_id INT NOT NULL, changed_by_id INT DEFAULT NULL, INDEX idx_status_change_order (order_id, changed_at), INDEX IDX_507E1EBF8D9F6D38 (order_id), INDEX IDX_507E1EBF828AD0A0 (changed_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE product (id INT AUTO_INCREMENT NOT NULL, name VARCHAR(150) NOT NULL, sku VARCHAR(32) NOT NULL, cost_cents INT NOT NULL, price_cents INT NOT NULL, active TINYINT NOT NULL, seats INT DEFAULT NULL, billing_period VARCHAR(8) NOT NULL, created_at DATETIME NOT NULL, UNIQUE INDEX uniq_product_sku (sku), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE sales_order (id INT AUTO_INCREMENT NOT NULL, number VARCHAR(20) DEFAULT NULL, status VARCHAR(20) NOT NULL, discount_percent INT DEFAULT 0 NOT NULL, manual_discount_percent INT DEFAULT 0 NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, customer_id INT NOT NULL, created_by_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_36D222E96901F54 (number), INDEX idx_order_status_created (status, created_at), INDEX idx_order_created (created_at), INDEX IDX_36D222E9395C3F3 (customer_id), INDEX IDX_36D222EB03A8386 (created_by_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE messenger_messages (id BIGINT AUTO_INCREMENT NOT NULL, body LONGTEXT NOT NULL, headers LONGTEXT NOT NULL, queue_name VARCHAR(190) NOT NULL, created_at DATETIME NOT NULL, available_at DATETIME NOT NULL, delivered_at DATETIME DEFAULT NULL, INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id), PRIMARY KEY (id))');
        $this->addSql('ALTER TABLE media ADD CONSTRAINT FK_6A2CA10CA2B28FE8 FOREIGN KEY (uploaded_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE media ADD CONSTRAINT FK_6A2CA10C4584665A FOREIGN KEY (product_id) REFERENCES product (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_item ADD CONSTRAINT FK_52EA1F098D9F6D38 FOREIGN KEY (order_id) REFERENCES sales_order (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_item ADD CONSTRAINT FK_52EA1F094584665A FOREIGN KEY (product_id) REFERENCES product (id)');
        $this->addSql('ALTER TABLE order_status_change ADD CONSTRAINT FK_507E1EBF8D9F6D38 FOREIGN KEY (order_id) REFERENCES sales_order (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE order_status_change ADD CONSTRAINT FK_507E1EBF828AD0A0 FOREIGN KEY (changed_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE sales_order ADD CONSTRAINT FK_36D222E9395C3F3 FOREIGN KEY (customer_id) REFERENCES customer (id)');
        $this->addSql('ALTER TABLE sales_order ADD CONSTRAINT FK_36D222EB03A8386 FOREIGN KEY (created_by_id) REFERENCES app_user (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE media DROP FOREIGN KEY FK_6A2CA10CA2B28FE8');
        $this->addSql('ALTER TABLE media DROP FOREIGN KEY FK_6A2CA10C4584665A');
        $this->addSql('ALTER TABLE order_item DROP FOREIGN KEY FK_52EA1F098D9F6D38');
        $this->addSql('ALTER TABLE order_item DROP FOREIGN KEY FK_52EA1F094584665A');
        $this->addSql('ALTER TABLE order_status_change DROP FOREIGN KEY FK_507E1EBF8D9F6D38');
        $this->addSql('ALTER TABLE order_status_change DROP FOREIGN KEY FK_507E1EBF828AD0A0');
        $this->addSql('ALTER TABLE sales_order DROP FOREIGN KEY FK_36D222E9395C3F3');
        $this->addSql('ALTER TABLE sales_order DROP FOREIGN KEY FK_36D222EB03A8386');
        $this->addSql('DROP TABLE app_user');
        $this->addSql('DROP TABLE customer');
        $this->addSql('DROP TABLE media');
        $this->addSql('DROP TABLE order_item');
        $this->addSql('DROP TABLE order_status_change');
        $this->addSql('DROP TABLE product');
        $this->addSql('DROP TABLE sales_order');
        $this->addSql('DROP TABLE messenger_messages');
    }
}
