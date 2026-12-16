<?php

namespace App\Models;

use CodeIgniter\Model;

/** Journal de la caisse : une ligne par mouvement, en écriture seule (aucune modification, aucune suppression hors service d'essai). */
class BarTicketEventModel extends Model
{
    protected $table         = 'bar_ticket_events';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $allowedFields = [
        'created_at', 'service_id', 'ticket_id', 'ticket_number', 'event', 'bartender_name', 'client_name',
        'product_id', 'product_name', 'unit_price', 'quantity', 'amount', 'ticket_total', 'minutes_since_added', 'late', 'detail', 'device_name',
    ];

    /** Un retrait fait plus tard que ce délai après l'ajout du produit est signalé (en deçà : correction d'une faute de frappe, a priori). */
    public const LATE_AFTER_MINUTES = 5;

    public const EVENTS = [
        'service_opened'    => 'Service ouvert',
        'service_closed'    => 'Service clôturé',
        'bartender_changed' => 'Changement de barman',
        'ticket_opened'     => 'Ticket ouvert',
        'line_added'        => 'Ajout',
        'line_removed'      => 'Retrait',
        'ticket_paid'       => 'Ticket payé',
        'ticket_cancelled'  => 'Ticket annulé',
        'payment_corrected' => 'Paiement corrigé',
    ];

    /** Minutes écoulées depuis le dernier ajout de ce produit sur ce ticket (null : ajouté avant la mise en route du journal). */
    public function minutesSinceAdded(int $ticketId, int $productId, string $now): ?int
    {
        $row = $this->select('MAX(created_at) AS at')->where('ticket_id', $ticketId)->where('product_id', $productId)
            ->where('event', 'line_added')->first();
        if (!$row || !$row->at) {
            return null;
        }
        return intdiv(max(0, strtotime($now) - strtotime($row->at)), 60);
    }

    public function forService(int $serviceId, ?int $ticketId = null, bool $onlyAlerts = false): array
    {
        $builder = $this->where('service_id', $serviceId);
        if ($ticketId) {
            $builder->where('ticket_id', $ticketId);
        }
        if ($onlyAlerts) {
            $builder->whereIn('event', ['line_removed', 'ticket_cancelled', 'payment_corrected']);
        }
        return $builder->orderBy('created_at')->orderBy('id')->findAll();
    }

    /**
     * Retraits (tous, et tardifs) et annulations d'un service, avec leur valeur.
     * Une annulation ne compte que si le ticket avait des consommations.
     */
    public function alerts(int $serviceId): array
    {
        $a = ['removed' => 0, 'removed_amount' => 0.0, 'late' => 0, 'late_amount' => 0.0, 'cancelled' => 0, 'cancelled_amount' => 0.0];
        foreach ($this->where('service_id', $serviceId)->whereIn('event', ['line_removed', 'ticket_cancelled'])->findAll() as $e) {
            if ($e->event === 'line_removed') {
                $a['removed']++;
                $a['removed_amount'] += abs((float) $e->amount);
                if ($e->late) {
                    $a['late']++;
                    $a['late_amount'] += abs((float) $e->amount);
                }
            } elseif ((float) $e->amount != 0.0) {
                $a['cancelled']++;
                $a['cancelled_amount'] += abs((float) $e->amount);
            }
        }
        foreach (['removed_amount', 'late_amount', 'cancelled_amount'] as $k) {
            $a[$k] = round($a[$k], 2);
        }
        return $a;
    }
}
