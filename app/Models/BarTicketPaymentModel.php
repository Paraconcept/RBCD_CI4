<?php

namespace App\Models;

use CodeIgniter\Model;

class BarTicketPaymentModel extends Model
{
    protected $table         = 'bar_ticket_payments';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $allowedFields = ['ticket_id', 'method', 'amount', 'tip'];

    public const METHODS = ['cash' => 'espèces', 'bancontact' => 'Bancontact'];

    /** Parts de plusieurs tickets, rangées par ticket, dans l'ordre de saisie. */
    public function forTickets(array $ticketIds): array
    {
        if (!$ticketIds) {
            return [];
        }
        $byTicket = [];
        foreach ($this->whereIn('ticket_id', $ticketIds)->orderBy('id')->findAll() as $p) {
            $byTicket[(int) $p->ticket_id][] = $p;
        }
        return $byTicket;
    }

    /** « 30,00 € en espèces + 17,00 € en Bancontact (dont 2,00 € de pourboire) » : encaissé par mode, espèces d'abord. */
    public static function describe(array $payments): string
    {
        $byMethod = [];
        $tips     = 0.0;
        foreach ($payments as $p) {
            $byMethod[$p->method] = ($byMethod[$p->method] ?? 0) + (float) $p->amount + (float) ($p->tip ?? 0);
            $tips += (float) ($p->tip ?? 0);
        }
        $parts = [];
        foreach (self::METHODS as $m => $label) {
            if (isset($byMethod[$m])) {
                $parts[] = number_format($byMethod[$m], 2, ',', ' ') . ' € en ' . $label;
            }
        }
        return implode(' + ', $parts) . ($tips > 0.004 ? ' (dont ' . number_format($tips, 2, ',', ' ') . ' € de pourboire)' : '');
    }

    public static function tips(array $payments): float
    {
        return round(array_sum(array_map(static fn ($p) => (float) ($p->tip ?? 0), $payments)), 2);
    }
}
