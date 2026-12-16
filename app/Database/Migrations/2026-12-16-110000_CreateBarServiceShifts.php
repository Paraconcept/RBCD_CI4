<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Relais des barmen pendant un service : une ligne par barman, de sa prise de service à son départ (ou à la clôture).
 * bar_services.bartender_member_id reste celui qui a ouvert ; le barman en service est celui de la ligne sans ended_at.
 */
class CreateBarServiceShifts extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'service_id' => ['type' => 'INT', 'unsigned' => true],
            'member_id'  => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'started_at' => ['type' => 'DATETIME'],
            'ended_at'   => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['service_id', 'started_at']);
        $this->forge->addForeignKey('service_id', 'bar_services', 'id', 'CASCADE', 'CASCADE');
        $this->forge->addForeignKey('member_id', 'members', 'id', 'CASCADE', 'SET NULL');
        $this->forge->createTable('bar_service_shifts', false, ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_general_ci']);

        $this->db->query('INSERT INTO bar_service_shifts (service_id, member_id, started_at, ended_at)
            SELECT id, bartender_member_id, opened_at, closed_at FROM bar_services');

        $this->db->query("ALTER TABLE bar_ticket_events MODIFY event ENUM('service_opened', 'service_closed', 'bartender_changed', 'ticket_opened', 'line_added',
            'line_removed', 'ticket_paid', 'ticket_cancelled', 'payment_corrected') NOT NULL");
    }

    public function down()
    {
        $this->db->query("DELETE FROM bar_ticket_events WHERE event = 'bartender_changed'");
        $this->db->query("ALTER TABLE bar_ticket_events MODIFY event ENUM('service_opened', 'service_closed', 'ticket_opened', 'line_added',
            'line_removed', 'ticket_paid', 'ticket_cancelled', 'payment_corrected') NOT NULL");
        $this->forge->dropTable('bar_service_shifts', true);
    }
}
