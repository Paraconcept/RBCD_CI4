<?php

namespace App\Models;

use CodeIgniter\Model;

/** Barmen successifs d'un service (relais en cours de service). */
class BarServiceShiftModel extends Model
{
    protected $table         = 'bar_service_shifts';
    protected $primaryKey    = 'id';
    protected $returnType    = 'object';
    protected $allowedFields = ['service_id', 'member_id', 'started_at', 'ended_at'];

    /** Relais des services demandés, dans l'ordre, indexés par service. */
    public function forServices(array $serviceIds): array
    {
        if (!$serviceIds) {
            return [];
        }
        $rows = $this->db->table('bar_service_shifts sh')
            ->select("sh.*, CONCAT(m.last_name, ' ', m.first_name) AS member_name")
            ->join('members m', 'm.id = sh.member_id', 'left')
            ->whereIn('sh.service_id', $serviceIds)
            ->orderBy('sh.started_at')->orderBy('sh.id')
            ->get()->getResultObject();
        $out = [];
        foreach ($rows as $r) {
            $r->member_name = $r->member_name ? mb_strtoupper($r->member_name, 'UTF-8') : null;
            $out[(int) $r->service_id][] = $r;
        }
        return $out;
    }

    public function forService(int $serviceId): array
    {
        return $this->forServices([$serviceId])[$serviceId] ?? [];
    }

    /** Barman en service : le dernier relais commencé. */
    public function current(int $serviceId): ?object
    {
        $shifts = $this->forService($serviceId);
        return $shifts ? end($shifts) : null;
    }

    /** Barman qui tenait la caisse à ce moment-là (ticket réimprimé après un relais). */
    public static function at(array $shifts, ?string $datetime): ?object
    {
        $found = $shifts[0] ?? null;
        foreach ($shifts as $s) {
            if ($datetime !== null && $s->started_at <= $datetime) {
                $found = $s;
            }
        }
        return $found;
    }

    /** « DUPONT JEAN 14:02 → 16:31 · MARTIN LUC 16:31 → 19:05 » */
    public static function describe(array $shifts, string $sep = ' · '): string
    {
        return implode($sep, array_map(static fn ($s) => ($s->member_name ?: '—') . ' ' . substr((string) $s->started_at, 11, 5)
            . ' → ' . ($s->ended_at ? substr((string) $s->ended_at, 11, 5) : '…'), $shifts));
    }
}
