<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Soirée Poule 5 Quilles : adresse e-mail des trois joueurs et envoi de la feuille récapitulative à chacun (case cochée).
 * Les poules déjà encodées n'envoient rien aux joueurs (send_to_x = 0).
 */
class AddSkittlesPlayerEmails extends Migration
{
    public function up(): void
    {
        $fields = [];
        foreach (['a', 'b', 'c'] as $k) {
            $fields[$k . '_email']   = ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true, 'after' => $k . '_license'];
            $fields['send_to_' . $k] = ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0, 'after' => $k . '_email'];
        }
        $this->forge->addColumn('scoreboard_skittles_pools', $fields);
    }

    public function down(): void
    {
        $this->forge->dropColumn('scoreboard_skittles_pools', ['a_email', 'send_to_a', 'b_email', 'send_to_b', 'c_email', 'send_to_c']);
    }
}
