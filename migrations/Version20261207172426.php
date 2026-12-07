<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Makine tipi iş şablonu sütunları (faz 8a).
 */
final class Version20261207172426 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Machine type templates';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE machine_type ADD template JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE machine_type ADD template_source VARCHAR(20) DEFAULT NULL');
        $this->addSql('ALTER TABLE machine_type ADD template_updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE machine_type DROP template');
        $this->addSql('ALTER TABLE machine_type DROP template_source');
        $this->addSql('ALTER TABLE machine_type DROP template_updated_at');
    }
}
