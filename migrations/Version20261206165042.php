<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Görev malzemesine iyimser kilit sürümü (onay ile eşzamanlı düzenleme birbirinin üzerine yazamaz).
 */
final class Version20261206165042 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Optimistic lock version on task materials';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE task_material ADD version INT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE task_material DROP version');
    }
}
