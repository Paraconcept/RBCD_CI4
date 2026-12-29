<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * La numérotation des tickets repart à 0001 chaque 1er janvier : un numéro n'est plus unique que dans son année.
 * L'année est celle de la date du service, pour qu'un service du 31 décembre qui passe minuit garde la même suite.
 */
class AddYearToBarTickets extends Migration
{
    public function up()
    {
        $this->db->query('ALTER TABLE bar_tickets ADD ticket_year SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER number');
        $this->db->query('UPDATE bar_tickets t JOIN bar_services s ON s.id = t.service_id SET t.ticket_year = YEAR(s.service_date)');
        $this->db->query('ALTER TABLE bar_tickets DROP INDEX number, ADD UNIQUE KEY bar_tickets_year_number (ticket_year, number)');
    }

    public function down()
    {
        // Échoue volontairement si deux années ont déjà le même numéro : rien ne doit être renuméroté
        $this->db->query('ALTER TABLE bar_tickets DROP INDEX bar_tickets_year_number, ADD UNIQUE KEY number (number)');
        $this->db->query('ALTER TABLE bar_tickets DROP COLUMN ticket_year');
    }
}
