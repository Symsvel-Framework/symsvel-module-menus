<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261207141100 extends AbstractMigration
{
    public function up(Schema $schema): void
    {
        $menu = $schema->createTable('symsvel_menus');
        $menu->addColumn('id', 'string', ['length' => 32]);
        $menu->addColumn('menu_scope', 'string', ['length' => 8]);
        $menu->addColumn('menu_key', 'string', ['length' => 160]);
        $menu->addColumn('generation', 'integer');
        $menu->setPrimaryKey(['id']);
        $menu->addUniqueIndex(['menu_scope', 'menu_key'], 'uniq_menu_scope_key');

        $entry = $schema->createTable('symsvel_menu_items');
        $entry->addColumn('menu_id', 'string', ['length' => 32]);
        $entry->addColumn('item_id', 'integer');
        $entry->addColumn('parent_id', 'integer', ['notnull' => false]);
        $entry->addColumn('sort_order', 'integer');
        $entry->addColumn('kind', 'string', ['length' => 16]);
        $entry->addColumn('target', 'string', ['length' => 2048, 'notnull' => false]);
        $entry->addColumn('labels', 'text');
        $entry->setPrimaryKey(['menu_id', 'item_id']);
        $entry->addForeignKeyConstraint('symsvel_menus', ['menu_id'], ['id'], [], 'fk_menu_item_menu');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('symsvel_menu_items');
        $schema->dropTable('symsvel_menus');
    }
}
