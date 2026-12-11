<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Abgeschlossene Auftraege ausblenden (job.hidden_at).
 */
final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'job.hidden_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE job ADD hidden_at DATETIME DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE job DROP hidden_at');
    }
}
