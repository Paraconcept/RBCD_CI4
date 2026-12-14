<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddSaladPicksToScoreboardMatches extends Migration
{
    public function up(): void
    {
        // Quick Pick : figures tirées coup après coup + figure en cours, pour l'annulation après un rechargement
        $this->forge->addColumn('scoreboard_matches', [
            'salad_picks' => ['type' => 'MEDIUMTEXT', 'null' => true, 'after' => 'salad_state'],
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('scoreboard_matches', 'salad_picks');
    }
}
