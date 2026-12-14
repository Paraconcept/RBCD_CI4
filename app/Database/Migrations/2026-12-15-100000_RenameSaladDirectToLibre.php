<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class RenameSaladDirectToLibre extends Migration
{
    public function up(): void
    {
        $this->rename('Direct', 'Libre');
    }

    public function down(): void
    {
        $this->rename('Libre', 'Direct');
    }

    // Les parties terminées gardent le nom de figure sous lequel elles ont été jouées
    private function rename(string $from, string $to): void
    {
        $this->db->table('scoreboard_salad_figures')
            ->where('is_builtin', 1)->where('label', $from)
            ->update(['label' => $to]);

        $this->db->query(
            'UPDATE scoreboard_matches SET salad_figures = REPLACE(salad_figures, ?, ?) WHERE salad_figures IS NOT NULL AND status <> ?',
            ['"' . $from . '"', '"' . $to . '"', 'finished']
        );
    }
}
