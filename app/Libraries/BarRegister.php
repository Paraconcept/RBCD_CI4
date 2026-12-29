<?php

namespace App\Libraries;

use App\Models\BarClientModel;
use App\Models\BarProductModel;
use App\Models\BarServiceModel;
use App\Models\BarServiceShiftModel;
use App\Models\BarTicketLineModel;
use App\Models\BarTicketModel;
use App\Models\BarTicketEventModel;
use App\Models\BarTicketPaymentModel;
use App\Filters\ScoreboardDeviceFilter;
use CodeIgniter\Database\BaseConnection;

/**
 * Règles de la caisse du bar. Un service = une enveloppe ; une fois clôturé, plus rien n'y change.
 * Les tickets ne sont jamais supprimés (annulés et tracés) et leurs numéros se suivent sans trou ;
 * seule exception : le dernier service, effacé en entier s'il n'était qu'un essai.
 * Chaque erreur prévue est une BarRegisterException au message prêt à afficher au barman.
 * Chaque mouvement est inscrit au journal (bar_ticket_events), dans la même transaction que le mouvement lui-même.
 */
class BarRegister
{
    /** Surplus maximal d'un ticket payé en plusieurs parts : au-delà, c'est une faute de frappe (120 € au lieu de 12 €). */
    public const MAX_SURPLUS = 10;

    /** Pourboire SumUp maximal d'un ticket, même raison. */
    public const MAX_TIP = 10;

    private BaseConnection $db;
    private BarServiceModel $services;
    private BarServiceShiftModel $shifts;
    private BarTicketModel $tickets;
    private BarTicketLineModel $lines;
    private BarTicketPaymentModel $payments;
    private BarClientModel $clients;
    private BarProductModel $products;
    private BarTicketEventModel $events;
    /** Nom du barman en service, pour le journal */
    private array $bartenders = [];

    public function __construct()
    {
        $this->db       = db_connect();
        $this->services = new BarServiceModel();
        $this->shifts   = new BarServiceShiftModel();
        $this->tickets  = new BarTicketModel();
        $this->lines    = new BarTicketLineModel();
        $this->payments = new BarTicketPaymentModel();
        $this->clients  = new BarClientModel();
        $this->products = new BarProductModel();
        $this->events   = new BarTicketEventModel();
    }

    public static function now(): string
    {
        return date('Y-m-d H:i:s');
    }

    // ------------------------------------------------------------------ services

    public function openService(string $period, int $bartenderId, ?float $openingFloat, ?string $date = null): object
    {
        if (!isset(BarServiceModel::PERIODS[$period])) {
            throw new BarRegisterException('Choisissez le service : après-midi ou soir.');
        }
        if (!$this->db->table('members')->where('id', $bartenderId)->countAllResults()) {
            throw new BarRegisterException('Choisissez dans la liste la personne qui ouvre.');
        }
        if ($openingFloat === null || $openingFloat < 0 || $openingFloat > 10000) {
            throw new BarRegisterException('Comptez le fond de caisse et encodez le montant trouvé.');
        }

        $open = $this->services->getOpen();
        if ($open) {
            throw new BarRegisterException('Le ' . BarServiceModel::periodLabel($open->period) . ' du ' . date('d/m/Y', strtotime($open->service_date))
                . ' (' . $open->envelope_code . ') n\'est pas clôturé : clôturez-le avant d\'en ouvrir un autre.');
        }

        $date   = $date ?? date('Y-m-d');
        $number = $this->services->nextNumberFor($date);
        if ($number > BarServiceModel::MAX_PER_DAY) {
            throw new BarRegisterException('Déjà ' . BarServiceModel::MAX_PER_DAY . ' services aujourd\'hui : impossible d\'en ouvrir un de plus.');
        }

        $this->db->transStart();
        try {
            $id = $this->services->insert([
                'service_date'        => $date,
                'period'              => $period,
                'number'              => $number,
                'envelope_code'       => BarServiceModel::envelopeCode($date, $number),
                'status'              => 'open',
                'bartender_member_id' => $bartenderId,
                'opening_float'       => round($openingFloat, 2),
                'expected_float'      => BarServiceModel::openingFloat(),
                'opened_at'           => self::now(),
            ]);
        } catch (\Throwable $e) {
            $id = false;
        }
        if (!$id) {
            $this->db->transRollback();
            // Index unique « un seul service ouvert » : une autre tablette a ouvert un service au même instant
            throw new BarRegisterException('Un service vient d\'être ouvert sur un autre appareil. Rechargez la page.');
        }
        $this->shifts->insert(['service_id' => (int) $id, 'member_id' => $bartenderId, 'started_at' => self::now()]);
        $this->log((int) $id, 'service_opened', ['detail' => 'Fond de caisse : ' . self::eur($openingFloat)]);
        $this->db->transComplete();

        return $this->services->getWithNames((int) $id);
    }

    /** Relais en cours de service : le barman sortant part, l'entrant reprend la caisse (tickets ouverts compris). */
    public function changeBartender(int $serviceId, int $memberId): object
    {
        $this->openServiceOrFail($serviceId);
        if (!$this->db->table('members')->where('id', $memberId)->countAllResults()) {
            throw new BarRegisterException('Choisissez dans la liste la personne qui prend le relais.');
        }
        $current = $this->shifts->current($serviceId);
        if ($current && (int) $current->member_id === $memberId) {
            throw new BarRegisterException(($current->member_name ?: 'Cette personne') . ' est déjà au bar : choisissez la personne qui prend le relais.');
        }

        $now = self::now();
        $this->db->transStart();
        if ($current) {
            $this->shifts->update((int) $current->id, ['ended_at' => $now]);
        }
        $this->shifts->insert(['service_id' => $serviceId, 'member_id' => $memberId, 'started_at' => $now]);
        unset($this->bartenders[$serviceId]);
        $this->log($serviceId, 'bartender_changed', [
            'created_at' => $now,
            'detail'     => ($current && $current->member_name ? $current->member_name : '—') . ' → ' . $this->memberName($memberId),
        ]);
        $this->db->transComplete();

        return $this->services->getWithNames($serviceId);
    }

    /** Barman qui tient la caisse en ce moment (celui qui a ouvert, s'il n'y a pas eu de relais). */
    public function currentBartenderId(object $service): ?int
    {
        $current = $this->shifts->current((int) $service->id);
        $id = $current ? $current->member_id : $service->bartender_member_id;
        return $id ? (int) $id : null;
    }

    /** Chiffres du service, recalculés à partir des tickets (écran de clôture et récapitulatif). */
    public function summary(int $serviceId): array
    {
        $byStatus = $this->db->table('bar_tickets')
            ->select('status, COUNT(*) AS n, MIN(opened_at) AS first_at, MAX(COALESCE(paid_at, cancelled_at, opened_at)) AS last_at')
            ->where('service_id', $serviceId)
            ->groupBy('status')
            ->get()->getResultObject();

        $s = ['open' => 0, 'paid' => 0, 'cancelled' => 0, 'cash' => 0.0, 'cash_count' => 0, 'bancontact' => 0.0, 'bancontact_count' => 0,
              'split' => 0, 'tips' => 0.0, 'first_at' => null, 'last_at' => null];
        foreach ($byStatus as $r) {
            $s[$r->status] += (int) $r->n;
            $s['first_at'] = $s['first_at'] === null ? $r->first_at : min($s['first_at'], $r->first_at);
            $s['last_at']  = max((string) $s['last_at'], (string) $r->last_at) ?: null;
        }

        // Les *_count sont des paiements, pas des tickets : un ticket partagé compte une fois par part (comme les transactions SumUp).
        // Le pourboire est compté dans son mode : le total Bancontact est celui de SumUp.
        $byMethod = $this->db->table('bar_ticket_payments p')
            ->select('p.method, COUNT(*) AS n, SUM(p.amount + p.tip) AS amount, SUM(p.tip) AS tip')
            ->join('bar_tickets t', 't.id = p.ticket_id')
            ->where('t.service_id', $serviceId)->where('t.status', 'paid')
            ->groupBy('p.method')
            ->get()->getResultObject();
        foreach ($byMethod as $r) {
            $s[$r->method]            = round((float) $r->amount, 2);
            $s[$r->method . '_count'] = (int) $r->n;
            $s['tips']               += (float) $r->tip;
        }
        $s['tips'] = round($s['tips'], 2);
        $s['split'] = $this->db->table('bar_ticket_payments p')
            ->select('p.ticket_id')
            ->join('bar_tickets t', 't.id = p.ticket_id')
            ->where('t.service_id', $serviceId)->where('t.status', 'paid')
            ->groupBy('p.ticket_id')->having('COUNT(*) >', 1)
            ->countAllResults();
        // total = encaissé (espèces + Bancontact, pourboires compris) ; sales = ventes (tickets) ;
        // surplus = arrondis laissés au club par les parts ; tips = pourboires SumUp
        $s['total'] = round($s['cash'] + $s['bancontact'], 2);
        $sales = $this->db->table('bar_tickets')->select('COALESCE(SUM(total), 0) AS t')
            ->where('service_id', $serviceId)->where('status', 'paid')->get()->getRowObject();
        $s['sales']   = round((float) $sales->t, 2);
        $s['surplus'] = round($s['total'] - $s['tips'] - $s['sales'], 2);

        $vat = $this->db->table('bar_ticket_lines l')
            ->select('l.vat_group, SUM(l.unit_price * l.quantity) AS amount')
            ->join('bar_tickets t', 't.id = l.ticket_id')
            ->where('t.service_id', $serviceId)->where('t.status', 'paid')
            ->groupBy('l.vat_group')
            ->get()->getResultObject();
        $s['vat_b'] = $s['vat_g'] = $s['vat_d'] = 0.0;
        foreach ($vat as $v) {
            $s['vat_' . strtolower($v->vat_group)] = round((float) $v->amount, 2);
        }

        $range = $this->db->table('bar_tickets')->select('MIN(number) AS lo, MAX(number) AS hi')->where('service_id', $serviceId)->get()->getRowObject();
        $s['first_number'] = $range->lo ? (int) $range->lo : null;
        $s['last_number']  = $range->hi ? (int) $range->hi : null;

        return $s;
    }

    /** Ventes payées du service par produit, dans l'ordre des catégories. */
    public function salesByProduct(int $serviceId): array
    {
        return $this->db->table('bar_ticket_lines l')
            ->select("l.product_name, l.unit_price, l.vat_group, SUM(l.quantity) AS quantity, SUM(l.unit_price * l.quantity) AS amount, COALESCE(c.name, 'Divers') AS category", false)
            ->join('bar_tickets t', 't.id = l.ticket_id')
            ->join('bar_products p', 'p.id = l.product_id', 'left')
            ->join('bar_categories c', 'c.id = p.category_id', 'left')
            ->where('t.service_id', $serviceId)->where('t.status', 'paid')
            ->groupBy(['l.product_name', 'l.unit_price', 'l.vat_group', 'c.name', 'c.sort_order'])
            ->orderBy('c.sort_order')->orderBy('l.product_name')
            ->get()->getResultObject();
    }

    /** $closingFloat est null pour une clôture depuis l'administration (service oublié : personne n'a compté la caisse). */
    public function closeService(int $serviceId, ?int $closerId = null, ?float $closingFloat = null): object
    {
        $service = $this->openServiceOrFail($serviceId);
        if ($closerId && !$this->db->table('members')->where('id', $closerId)->countAllResults()) {
            throw new BarRegisterException('Choisissez dans la liste la personne qui clôture.');
        }
        if ($closingFloat !== null && ($closingFloat < 0 || $closingFloat > 10000)) {
            throw new BarRegisterException('Comptez le fond de caisse et encodez le montant trouvé.');
        }

        $this->db->transStart();
        $s = $this->summary($serviceId);
        if ($s['open'] > 0) {
            $this->db->transRollback();
            throw new BarRegisterException($s['open'] === 1
                ? 'Il reste 1 ticket ouvert : réglez-le ou annulez-le avant de clôturer.'
                : 'Il reste ' . $s['open'] . ' tickets ouverts : réglez-les ou annulez-les avant de clôturer.');
        }
        $this->services->update($serviceId, [
            'status'              => 'closed',
            'closed_at'           => self::now(),
            'closed_by_member_id' => $closerId ?: $this->currentBartenderId($service),
            'closing_float'       => $closingFloat === null ? null : round($closingFloat, 2),
            'paid_count'          => $s['paid'],
            'cancelled_count'     => $s['cancelled'],
            'cash_total'          => $s['cash'],
            'bancontact_total'    => $s['bancontact'],
            'vat_b_total'         => $s['vat_b'],
            'vat_g_total'         => $s['vat_g'],
            'vat_d_total'         => $s['vat_d'],
        ]);
        $this->shifts->where('service_id', $serviceId)->where('ended_at', null)->set('ended_at', self::now())->update();
        $closer = $closerId ? $this->memberName($closerId) : null;
        $this->log($serviceId, 'service_closed', [
            'amount' => $s['total'],
            'detail' => 'Espèces ' . self::eur($s['cash']) . ' · Bancontact ' . self::eur($s['bancontact'])
                . ($closer ? ' · clôturé par ' . $closer : '')
                . ($closingFloat !== null ? ' · fond de caisse compté : ' . self::eur($closingFloat) : ' · depuis l\'administration'),
        ]);
        $this->db->transComplete();

        return $this->services->getWithNames($serviceId);
    }

    /** Dernier service enregistré : le seul qu'on peut supprimer. */
    public function lastServiceId(): ?int
    {
        $row = $this->services->selectMax('id')->first();
        return $row && $row->id ? (int) $row->id : null;
    }

    /**
     * Efface un service d'essai avec ses tickets, ainsi que les clients créés pour l'occasion.
     * Seulement le dernier service : les numéros de ticket et d'enveloppe repartent alors sans trou.
     */
    public function deleteService(int $serviceId): object
    {
        $service = $this->services->getWithNames($serviceId);
        if (!$service) {
            throw new BarRegisterException('Service introuvable.');
        }
        if ($serviceId !== $this->lastServiceId()) {
            throw new BarRegisterException('Seul le dernier service peut être supprimé : supprimez d\'abord les services plus récents.');
        }

        $ticketIds = array_map('intval', array_column(
            $this->db->table('bar_tickets')->select('id')->where('service_id', $serviceId)->get()->getResultArray(), 'id'
        ));
        $clientIds = array_map('intval', array_column(
            $this->db->table('bar_tickets')->distinct()->select('client_id')->where('service_id', $serviceId)->get()->getResultArray(), 'client_id'
        ));

        $this->db->transStart();
        if ($ticketIds) {
            $this->db->table('bar_ticket_lines')->whereIn('ticket_id', $ticketIds)->delete();
            $this->db->table('bar_tickets')->whereIn('id', $ticketIds)->delete();
        }
        $this->db->table('bar_services')->where('id', $serviceId)->delete();

        foreach ($clientIds as $clientId) {
            $client = $this->clients->find($clientId);
            if (!$client) {
                continue;
            }
            $last = $this->db->table('bar_tickets')->selectMax('opened_at')->where('client_id', $clientId)->get()->getRowObject();
            $lastVisit = $last->opened_at ?? null;
            // Un nom tapé pendant l'essai, qui n'a servi qu'à lui, disparaît ; un membre reste, avec sa vraie dernière visite
            if ($lastVisit === null && $client->member_id === null && $client->created_at >= $service->opened_at) {
                $this->clients->delete($clientId);
            } else {
                $this->clients->update($clientId, ['last_visit_at' => $lastVisit]);
            }
        }
        $this->db->transComplete();

        if (!$this->db->transStatus()) {
            throw new BarRegisterException('La suppression a échoué : rien n\'a été effacé.');
        }

        return $service;
    }

    // ------------------------------------------------------------------ tickets

    /** Ouvre un ticket au nom d'un client existant ($clientId) ou d'un nouveau client ($name). */
    public function createTicket(int $serviceId, ?int $clientId, ?string $name = null): object
    {
        $service = $this->openServiceOrFail($serviceId);

        if ($clientId) {
            $client = $this->clients->find($clientId);
        } elseif (mb_strlen(BarClientModel::normalize((string) $name)) >= 2) {
            $client = $this->clients->findOrCreate((string) $name);
        } else {
            $client = null;
        }
        if (!$client) {
            throw new BarRegisterException('Choisissez un client ou tapez son nom (2 lettres au moins).');
        }

        $now = self::now();
        $this->db->transStart();
        $year   = (int) substr($service->service_date, 0, 4);
        $number = $this->tickets->nextNumber($year);
        $id = $this->tickets->insert([
            'number'      => $number,
            'ticket_year' => $year,
            'service_id' => $serviceId,
            'client_id'  => $client->id,
            'status'     => 'open',
            'total'      => 0,
            'opened_at'  => $now,
            'updated_at' => $now,
        ]);
        $this->clients->update($client->id, ['last_visit_at' => $now]);
        $this->log($serviceId, 'ticket_opened', ['ticket_id' => (int) $id, 'ticket_number' => $number, 'client_name' => $client->name, 'ticket_total' => 0]);
        $this->db->transComplete();

        if (!$this->db->transStatus()) {
            throw new BarRegisterException('Le ticket n\'a pas pu être créé. Réessayez.');
        }

        return $this->tickets->withClient((int) $id);
    }

    /** Ajoute (+1) ou retire (−1) un produit ; une ligne tombée à zéro disparaît du ticket ouvert. */
    public function changeLine(int $ticketId, int $productId, int $delta): object
    {
        $ticket = $this->openTicketOrFail($ticketId);
        $delta  = $delta >= 0 ? 1 : -1;

        $this->db->transStart();
        $line    = $this->lines->where('ticket_id', $ticketId)->where('product_id', $productId)->first();
        $changed = null;
        if ($line) {
            $qty = (int) $line->quantity + $delta;
            if ($qty <= 0) {
                $this->lines->delete($line->id);
            } else {
                $this->lines->update($line->id, ['quantity' => $qty]);
            }
            $changed = ['name' => $line->product_name, 'price' => (float) $line->unit_price];
        } elseif ($delta > 0) {
            $product = $this->products->find($productId);
            if (!$product || !$product->is_active) {
                $this->db->transRollback();
                throw new BarRegisterException('Ce produit n\'est plus en vente.');
            }
            $this->lines->insert([
                'ticket_id'    => $ticketId,
                'product_id'   => $productId,
                'product_name' => $product->name,
                'unit_price'   => $product->price,
                'vat_group'    => $product->vat_group,
                'quantity'     => 1,
            ]);
            $changed = ['name' => $product->name, 'price' => (float) $product->price];
        }
        $this->refreshTotal($ticketId);
        if ($changed) {
            $this->logLine($ticket, $productId, $delta, $changed['name'], $changed['price']);
        }
        $this->db->transComplete();

        return $this->tickets->withClient((int) $ticket->id);
    }

    /**
     * $parts : paiement partagé, [['method' => 'cash'|'bancontact', 'amount' => 15.0, 'tip' => 1.0], ...] dont les montants font
     * le total du ticket ; le pourboire SumUp (facultatif, Bancontact seulement) vient en plus.
     * Sans parts, tout le ticket est payé avec $method.
     */
    public function pay(int $ticketId, string $method, ?array $parts = null): object
    {
        $this->openTicketOrFail($ticketId);
        if (!$this->lines->where('ticket_id', $ticketId)->countAllResults()) {
            throw new BarRegisterException('Le ticket est vide : ajoutez une consommation ou annulez-le.');
        }

        $this->db->transStart();
        $this->refreshTotal($ticketId);
        $ticket = $this->tickets->find($ticketId);
        try {
            $parts = $this->checkParts($parts ?: [['method' => $method, 'amount' => $ticket->total]], (float) $ticket->total);
        } catch (BarRegisterException $e) {
            $this->db->transRollback();
            throw $e;
        }
        $this->tickets->update($ticketId, ['status' => 'paid', 'payment_method' => self::overallMethod($parts), 'paid_at' => self::now(), 'updated_at' => self::now()]);
        $this->savePayments($ticketId, $parts);
        $this->logTicket($ticket, 'ticket_paid', ['amount' => (float) $ticket->total, 'ticket_total' => (float) $ticket->total, 'detail' => self::describeParts($parts, (float) $ticket->total)]);
        $this->db->transComplete();

        return $this->tickets->withClient($ticketId);
    }

    /**
     * Correction par le comité d'un paiement mal encodé (mauvais bouton, ticket d'équipe payé de deux façons).
     * Le contenu du ticket ne change pas ; si le service est clôturé, ses totaux figés sont recalculés.
     */
    public function correctPayment(int $ticketId, array $parts, ?int $memberId): object
    {
        $ticket = $this->tickets->find($ticketId);
        if (!$ticket) {
            throw new BarRegisterException('Ticket introuvable.');
        }
        if ($ticket->status !== 'paid') {
            throw new BarRegisterException('Seul un ticket payé peut voir son paiement corrigé.');
        }
        $parts = $this->checkParts($parts, (float) $ticket->total);

        $this->db->transStart();
        $before = BarTicketPaymentModel::describe($this->payments->where('ticket_id', $ticketId)->orderBy('id')->findAll());
        $this->payments->where('ticket_id', $ticketId)->delete();
        $this->savePayments($ticketId, $parts);
        $this->tickets->update($ticketId, [
            'payment_method'                 => self::overallMethod($parts),
            'payment_corrected_at'           => self::now(),
            'payment_corrected_by_member_id' => $memberId ?: null,
            'updated_at'                     => self::now(),
        ]);
        $by = $memberId ? $this->memberName($memberId) : null;
        $this->logTicket($ticket, 'payment_corrected', [
            'amount'       => (float) $ticket->total,
            'ticket_total' => (float) $ticket->total,
            'detail'       => 'Avant : ' . $before . ' → après : ' . self::describeParts($parts, (float) $ticket->total) . ($by ? ' · par ' . $by : ''),
        ]);
        $service = $this->services->find($ticket->service_id);
        if ($service->status === 'closed') {
            $s = $this->summary((int) $service->id);
            $this->services->update($service->id, ['cash_total' => $s['cash'], 'bancontact_total' => $s['bancontact']]);
        }
        $this->db->transComplete();

        return $this->tickets->withClient($ticketId);
    }

    /**
     * Parts validées (modes connus, montants positifs au centime), ou exception. La somme peut dépasser le total du ticket
     * (trois joueurs qui paient 12 € chacun un ticket de 35 €) : le surplus est un arrondi en faveur du club, plafonné.
     * Le pourboire SumUp d'une part Bancontact est à part, plafonné lui aussi.
     */
    private function checkParts(array $parts, float $total): array
    {
        if (count($parts) > 20) {
            throw new BarRegisterException('20 parts au maximum.');
        }
        $clean = [];
        $cents = 0;
        $tips  = 0;
        foreach ($parts as $p) {
            $m = is_array($p) ? ($p['method'] ?? null) : null;
            $a = is_array($p) && is_numeric($p['amount'] ?? null) ? (int) round((float) $p['amount'] * 100) : 0;
            if (!isset(BarTicketPaymentModel::METHODS[$m])) {
                throw new BarRegisterException('Choisissez le mode de paiement de chaque part : espèces ou Bancontact.');
            }
            if ($a <= 0) {
                throw new BarRegisterException('Chaque part doit avoir un montant.');
            }
            $t = is_array($p) && is_numeric($p['tip'] ?? null) ? (int) round((float) $p['tip'] * 100) : 0;
            if ($t < 0) {
                throw new BarRegisterException('Un pourboire ne peut pas être négatif.');
            }
            if ($t > 0 && $m !== 'bancontact') {
                throw new BarRegisterException('Le pourboire SumUp ne s\'ajoute qu\'à un paiement par Bancontact.');
            }
            $clean[] = ['method' => $m, 'amount' => $a / 100, 'tip' => $t / 100];
            $cents  += $a;
            $tips   += $t;
        }
        if (!$clean) {
            throw new BarRegisterException('Choisissez le mode de paiement : espèces ou Bancontact.');
        }
        $due = (int) round($total * 100);
        if ($cents < $due) {
            throw new BarRegisterException('Il manque ' . number_format(($due - $cents) / 100, 2, ',', ' ') . ' € : les parts font '
                . number_format($cents / 100, 2, ',', ' ') . ' € pour un ticket de ' . number_format($total, 2, ',', ' ') . ' €.');
        }
        if ($cents - $due > self::MAX_SURPLUS * 100) {
            throw new BarRegisterException('Les parts dépassent le ticket de plus de ' . self::MAX_SURPLUS . ' € : vérifiez les montants.');
        }
        if ($tips > self::MAX_TIP * 100) {
            throw new BarRegisterException('Plus de ' . self::MAX_TIP . ' € de pourboire : vérifiez le montant.');
        }
        return $clean;
    }

    private function savePayments(int $ticketId, array $parts): void
    {
        foreach ($parts as $p) {
            $this->payments->insert(['ticket_id' => $ticketId, 'method' => $p['method'], 'amount' => $p['amount'], 'tip' => $p['tip']]);
        }
    }

    // Deux parts payées du même mode restent « cash » ou « bancontact » : « mixed » ne dit que le mélange des deux
    private static function overallMethod(array $parts): string
    {
        $methods = array_unique(array_column($parts, 'method'));
        return count($methods) === 1 ? $methods[0] : 'mixed';
    }

    /** Annulation tracée ; l'opérateur est le barman en service. */
    public function cancel(int $ticketId, ?string $reason = null): object
    {
        $ticket  = $this->openTicketOrFail($ticketId);
        $service = $this->services->find($ticket->service_id);
        $reason  = trim((string) $reason);

        $this->db->transStart();
        $this->tickets->update($ticketId, [
            'status'                 => 'cancelled',
            'cancelled_at'           => self::now(),
            'cancelled_by_member_id' => $this->currentBartenderId($service),
            'cancel_reason'          => $reason !== '' ? mb_substr($reason, 0, 255) : null,
            'updated_at'             => self::now(),
        ]);
        // La valeur du ticket au moment de l'annulation, et son contenu : ce qui n'a pas été payé
        $items = implode(', ', array_map(static fn ($l) => (int) $l->quantity . ' × ' . $l->product_name,
            $this->lines->where('ticket_id', $ticketId)->orderBy('id')->findAll()));
        $this->logTicket($ticket, 'ticket_cancelled', [
            'amount'       => -(float) $ticket->total,
            'ticket_total' => (float) $ticket->total,
            'detail'       => mb_substr(($reason !== '' ? '« ' . $reason . ' »' : 'Sans raison') . ($items ? ' · ' . $items : ' · ticket vide'), 0, 255),
        ]);
        $this->db->transComplete();

        return $this->tickets->withClient($ticketId);
    }

    // ------------------------------------------------------------------ journal

    private function log(int $serviceId, string $event, array $data = []): void
    {
        if (!array_key_exists($serviceId, $this->bartenders)) {
            $current = $this->shifts->current($serviceId);
            $this->bartenders[$serviceId] = $current ? $current->member_name : null;
        }
        $device = ScoreboardDeviceFilter::device();
        $this->events->insert($data + [
            'created_at'     => self::now(),
            'service_id'     => $serviceId,
            'event'          => $event,
            'bartender_name' => $this->bartenders[$serviceId],
            'device_name'    => $device ? $device->name : (ScoreboardDeviceFilter::isCommittee() ? 'Comité (connecté)' : null),
        ]);
    }

    private function logTicket(object $ticket, string $event, array $data = []): void
    {
        $client = $ticket->client_name ?? $this->tickets->withClient((int) $ticket->id)->client_name;
        $this->log((int) $ticket->service_id, $event, $data + [
            'ticket_id'     => (int) $ticket->id,
            'ticket_number' => (int) $ticket->number,
            'client_name'   => $client,
        ]);
    }

    private function logLine(object $ticket, int $productId, int $delta, string $name, float $price): void
    {
        $now   = self::now();
        $total = (float) $this->tickets->find((int) $ticket->id)->total;
        $data  = [
            'product_id'   => $productId,
            'product_name' => $name,
            'unit_price'   => $price,
            'quantity'     => $delta,
            'amount'       => round($delta * $price, 2),
            'ticket_total' => $total,
            'created_at'   => $now,
        ];
        if ($delta < 0) {
            $minutes = $this->events->minutesSinceAdded((int) $ticket->id, $productId, $now);
            $data['minutes_since_added'] = $minutes;
            $data['late'] = $minutes === null || $minutes >= BarTicketEventModel::LATE_AFTER_MINUTES ? 1 : 0;
        }
        $this->logTicket($ticket, $delta > 0 ? 'line_added' : 'line_removed', $data);
    }

    private function memberName(int $memberId): ?string
    {
        $m = $this->db->table('members')->select('first_name, last_name')->where('id', $memberId)->get()->getRowObject();
        return $m ? mb_strtoupper($m->last_name . ' ' . $m->first_name, 'UTF-8') : null;
    }

    private static function describeParts(array $parts, float $total): string
    {
        $text = BarTicketPaymentModel::describe(array_map(static fn ($p) => (object) $p, $parts));
        $over = array_sum(array_column($parts, 'amount')) - $total;
        return $text . ($over > 0.004 ? ' · ' . self::eur($over) . ' d\'arrondi' : '');
    }

    private static function eur(float $n): string
    {
        return number_format($n, 2, ',', ' ') . ' €';
    }

    private function refreshTotal(int $ticketId): void
    {
        $row = $this->db->table('bar_ticket_lines')->select('COALESCE(SUM(unit_price * quantity), 0) AS total')->where('ticket_id', $ticketId)->get()->getRowObject();
        $this->tickets->update($ticketId, ['total' => round((float) $row->total, 2), 'updated_at' => self::now()]);
    }

    private function openServiceOrFail(int $serviceId): object
    {
        $service = $this->services->find($serviceId);
        if (!$service) {
            throw new BarRegisterException('Service introuvable.');
        }
        if ($service->status !== 'open') {
            throw new BarRegisterException('Ce service est clôturé : plus aucun ticket ne peut y être ajouté ou modifié.');
        }
        return $service;
    }

    private function openTicketOrFail(int $ticketId): object
    {
        $ticket = $this->tickets->find($ticketId);
        if (!$ticket) {
            throw new BarRegisterException('Ticket introuvable.');
        }
        $this->openServiceOrFail((int) $ticket->service_id);
        if ($ticket->status !== 'open') {
            throw new BarRegisterException('Le ticket n° ' . BarTicketModel::formatNumber((int) $ticket->number)
                . ($ticket->status === 'paid' ? ' est déjà réglé.' : ' est annulé.'));
        }
        return $ticket;
    }
}
