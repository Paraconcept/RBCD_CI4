<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/** Fond de caisse attendu, figé à l'ouverture : changer le réglage ne fausse pas les services passés. */
class AddExpectedFloatToBarServices extends Migration
{
    public function up(): void
    {
        $this->forge->addColumn('bar_services', [
            'expected_float' => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => true, 'after' => 'opening_float'],
        ]);
        $this->db->query('UPDATE bar_services SET expected_float = 200.00');
    }

    public function down(): void
    {
        $this->forge->dropColumn('bar_services', 'expected_float');
    }
}
