<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20260905201134 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add invoice table with unique constraint on order_id.';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql(<<<'SQL'
            CREATE TABLE invoice (
              id INT AUTO_INCREMENT NOT NULL,
              order_id INT NOT NULL,
              total_amount NUMERIC(10, 2) NOT NULL,
              tax_amount NUMERIC(10, 2) NOT NULL,
              created_at DATETIME NOT NULL,
              UNIQUE INDEX UNIQ_906517448D9F6D38 (order_id),
              PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`
        SQL);
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE invoice');
    }
}
