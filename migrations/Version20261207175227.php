<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Bildirim türleri: alt görev, stok kartı ve not (faz 8d).
 */
final class Version20261207175227 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Workflow and stock notifications';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE notification ADD note VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE notification ADD sub_task_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE notification ADD stock_item_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE notification ALTER comment_id DROP NOT NULL');
        $this->addSql('ALTER TABLE notification ADD FOREIGN KEY (sub_task_id) REFERENCES sub_task (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('ALTER TABLE notification ADD FOREIGN KEY (stock_item_id) REFERENCES stock_item (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_BF5476CAF26E5D72 ON notification (sub_task_id)');
        $this->addSql('CREATE INDEX IDX_BF5476CABC942FD ON notification (stock_item_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM notification WHERE comment_id IS NULL');
        $this->addSql('DROP INDEX IDX_BF5476CAF26E5D72');
        $this->addSql('DROP INDEX IDX_BF5476CABC942FD');
        $this->addSql('ALTER TABLE notification DROP note');
        $this->addSql('ALTER TABLE notification DROP sub_task_id');
        $this->addSql('ALTER TABLE notification DROP stock_item_id');
        $this->addSql('ALTER TABLE notification ALTER comment_id SET NOT NULL');
    }
}
