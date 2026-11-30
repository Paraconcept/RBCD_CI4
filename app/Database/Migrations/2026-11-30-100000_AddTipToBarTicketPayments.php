<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pourboire ajouté par le client sur le terminal SumUp : sans lui, le total Bancontact de la caisse ne correspond pas à SumUp.
 * `amount` reste la part du ticket ; `tip` vient en plus (parts Bancontact uniquement).
 */
class AddTipToBarTicketPayments extends Migration
{
    public function up()
    {
        $this->forge->addColumn('bar_ticket_payments', [
            'tip' => ['type' => 'DECIMAL', 'constraint' => '8,2', 'default' => 0, 'null' => false, 'after' => 'amount'],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('bar_ticket_payments', 'tip');
    }
}
