<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Promotions / rétrogradations / reclassements des joueurs, encodés par la Direction Sportive.
 * game_mode et les catégories reprennent les codes de categories_new / members_categories.
 */
class CreateMemberPromotionsTable extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'member_id'    => ['type' => 'INT', 'unsigned' => true],
            'season'       => ['type' => 'VARCHAR', 'constraint' => 9],
            'type'         => ['type' => 'VARCHAR', 'constraint' => 20],
            'game_mode'    => ['type' => 'VARCHAR', 'constraint' => 10],
            'old_category' => ['type' => 'VARCHAR', 'constraint' => 20],
            'new_category' => ['type' => 'VARCHAR', 'constraint' => 20],
            'created_at'   => ['type' => 'DATETIME', 'null' => true],
            'updated_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey('member_id');
        $this->forge->addKey('season');
        $this->forge->createTable('member_promotions', true, [
            'ENGINE'  => 'InnoDB',
            'CHARSET' => 'utf8mb4',
            'COLLATE' => 'utf8mb4_general_ci',
        ]);
    }

    public function down(): void
    {
        $this->forge->dropTable('member_promotions', true);
    }
}
