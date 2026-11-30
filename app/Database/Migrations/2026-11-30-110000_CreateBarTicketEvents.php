<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Journal de la caisse : chaque mouvement d'un ticket (ajout, retrait, paiement, annulation, correction) y laisse une ligne,
 * jamais modifiée. Un produit retiré d'un ticket ouvert ne disparaît plus sans trace.
 * Noms (barman, client, produit) copiés : le journal se lit tel quel, même si un nom change ensuite.
 */
class CreateBarTicketEvents extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id'             => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'created_at'     => ['type' => 'DATETIME'],
            'service_id'     => ['type' => 'INT', 'unsigned' => true],
            'ticket_id'      => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'ticket_number'  => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'event'          => ['type' => 'ENUM', 'constraint' => ['service_opened', 'service_closed', 'ticket_opened', 'line_added', 'line_removed', 'ticket_paid', 'ticket_cancelled', 'payment_corrected']],
            'bartender_name' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'client_name'    => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
            'product_id'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'product_name'   => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'unit_price'     => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => true],
            'quantity'       => ['type' => 'SMALLINT', 'null' => true],
            'amount'         => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => true],
            'ticket_total'   => ['type' => 'DECIMAL', 'constraint' => '8,2', 'null' => true],
            'minutes_since_added' => ['type' => 'INT', 'unsigned' => true, 'null' => true],
            'late'           => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            'detail'         => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'device_name'    => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['service_id', 'created_at']);
        $this->forge->addKey(['ticket_id', 'product_id']);
        $this->forge->addForeignKey('service_id', 'bar_services', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('bar_ticket_events', false, ['ENGINE' => 'InnoDB', 'DEFAULT CHARSET' => 'utf8mb4', 'COLLATE' => 'utf8mb4_general_ci']);
    }

    public function down()
    {
        $this->forge->dropTable('bar_ticket_events', true);
    }
}
