<?php

namespace App\Models;

use CodeIgniter\Model;

class BarServiceModel extends Model
{
    public const PERIODS = ['am' => 'Après-midi', 'soir' => 'Soir'];

    // Après cette heure, la caisse propose le service du soir par défaut
    public const EVENING_FROM = '17:00';

    // Le formulaire Trésorerie › Enveloppes accepte les numéros 01 à 05
    public const MAX_PER_DAY = 5;

    // Fond de caisse qui reste dans la caisse d'un service à l'autre, compté à chaque ouverture (réglable dans Caisse › Paramètres)
    public const FLOAT_SETTING = 'bar_opening_float';
    public const DEFAULT_FLOAT = 200.00;
    public const MAX_FLOAT     = 1000.00;

    protected $table         = 'bar_services';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $useTimestamps = true;
    protected $allowedFields = [
        'service_date', 'period', 'number', 'envelope_code', 'status', 'bartender_member_id', 'opening_float', 'expected_float',
        'opened_at', 'closed_at', 'closed_by_member_id', 'closing_float', 'paid_count', 'cancelled_count',
        'cash_total', 'bancontact_total', 'vat_b_total', 'vat_g_total', 'vat_d_total',
    ];

    public static function openingFloat(): float
    {
        return round((float) (new SiteSettingModel())->getSetting(self::FLOAT_SETTING, self::DEFAULT_FLOAT), 2);
    }

    /** Fond attendu pour ce service : celui du réglage au moment de son ouverture. */
    public static function expectedFloat(object $service): float
    {
        return $service->expected_float !== null ? (float) $service->expected_float : self::openingFloat();
    }

    /** Même nomenclature que Trésorerie › Enveloppes : E + JJ-MM- + numéro du service dans la journée (ex. E20-10-01). */
    public static function envelopeCode(string $date, int $number): string
    {
        return 'E' . date('d-m-', strtotime($date)) . str_pad((string) $number, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Le numéro d'enveloppe est le rang du service dans la journée, quelle que soit la période :
     * soirée seule → 01 ; après-midi puis soirée → 01 puis 02.
     */
    public function nextNumberFor(string $date): int
    {
        $row = $this->selectMax('number')->where('service_date', $date)->first();
        return (int) ($row->number ?? 0) + 1;
    }

    public static function periodLabel(string $period): string
    {
        return $period === 'am' ? "service de l'après-midi" : 'service du soir';
    }

    public function getOpen(): ?object
    {
        return $this->withNames()->where('s.status', 'open')->get()->getRowObject();
    }

    /** Avec ->shifts : les barmen successifs du service (relais). */
    public function getWithNames(int $id): ?object
    {
        $service = $this->withNames()->where('s.id', $id)->get()->getRowObject();
        if ($service) {
            $service->shifts = (new BarServiceShiftModel())->forService($id);
        }
        return $service;
    }

    public function getLastClosed(): ?object
    {
        return $this->withNames()->where('s.status', 'closed')->orderBy('s.closed_at', 'DESC')->limit(1)->get()->getRowObject();
    }

    public function getForAdmin(?int $year = null): array
    {
        $builder = $this->withNames();
        if ($year) {
            $builder->where('YEAR(s.service_date)', $year);
        }
        $services = $builder->orderBy('s.service_date', 'DESC')->orderBy('s.number', 'DESC')->get()->getResultObject();
        $shifts   = (new BarServiceShiftModel())->forServices(array_map(static fn ($s) => (int) $s->id, $services));
        foreach ($services as $s) {
            $s->shifts = $shifts[(int) $s->id] ?? [];
        }
        return $services;
    }

    private function withNames()
    {
        return $this->db->table('bar_services s')
            ->select("s.*, CONCAT(b.last_name, ' ', b.first_name) AS bartender_name, CONCAT(cl.last_name, ' ', cl.first_name) AS closer_name")
            ->join('members b', 'b.id = s.bartender_member_id', 'left')
            ->join('members cl', 'cl.id = s.closed_by_member_id', 'left');
    }
}
