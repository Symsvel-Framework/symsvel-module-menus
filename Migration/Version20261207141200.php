<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207141200 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $table = $schema->createTable('symsvel_menu_placements');
        $table->addColumn('menu_scope', 'string', ['length' => 8]);
        $table->addColumn('placement_key', 'string', ['length' => 160]);
        $table->addColumn('menu_id', 'string', ['length' => 32, 'notnull' => false]);
        $table->addColumn('generation', 'integer');
        $table->setPrimaryKey(['menu_scope', 'placement_key']);
        $table->addForeignKeyConstraint('symsvel_menus', ['menu_id'], ['id'], [], 'fk_menu_placement_menu');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('symsvel_menu_placements');
    }
}
