<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Eigene Arbeitszeit pro Person (user.work_days, z. B. Teilzeit) und
 * geloeschte Meldungen (notification.dismissed).
 */
final class Version20261211090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'user.work_days, notification.dismissed';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` ADD work_days JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE notification ADD dismissed TINYINT(1) DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE `user` DROP work_days');
        $this->addSql('ALTER TABLE notification DROP dismissed');
    }
}
