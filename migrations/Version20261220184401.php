<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261220184401 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add AI enrichment columns to product and the llm_usage_daily call-cap table.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product ADD ai_description LONGTEXT DEFAULT NULL, ADD ai_category VARCHAR(40) DEFAULT NULL, ADD ai_tags JSON DEFAULT NULL, ADD enriched_at DATETIME DEFAULT NULL');
        $this->addSql('CREATE TABLE llm_usage_daily (day DATE NOT NULL, calls INT UNSIGNED DEFAULT 0 NOT NULL, PRIMARY KEY (day)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE llm_usage_daily');
        $this->addSql('ALTER TABLE product DROP ai_description, DROP ai_category, DROP ai_tags, DROP enriched_at');
    }
}
