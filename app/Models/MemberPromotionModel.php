<?php

namespace App\Models;

use CodeIgniter\Model;

class MemberPromotionModel extends Model
{
    protected $table      = 'member_promotions';
    protected $primaryKey = 'id';
    protected $returnType = 'object';
    protected $useTimestamps = true;

    protected $allowedFields = [
        'member_id', 'season', 'type', 'game_mode', 'old_category', 'new_category',
    ];

    public const TYPES = [
        'promotion'        => 'Promotion',
        'relegation'       => 'Rétrogradation',
        'reclassification' => 'Reclassement',
    ];

    /** Disciplines dans l'ordre des tableaux de catégories (Petit Billard puis Grand Billard). */
    public const GAME_MODES = [
        'Petit Billard (2m30)' => [
            'PLPF'  => 'Partie Libre',
            'BPF'   => 'Bande',
            'C38_2' => 'Cadre 38/2',
            'C57_2' => 'Cadre 57/2',
            'B3PF'  => '3 Bandes',
        ],
        'Grand Billard (2m84)' => [
            'PLGF'  => 'Partie Libre',
            'BGF'   => 'Bande',
            'C47_2' => 'Cadre 47/2',
            'C47_1' => 'Cadre 47/1',
            'C71_2' => 'Cadre 71/2',
            'B3GF'  => '3 Bandes',
        ],
    ];

    public static function gameModeLabel(string $mode): string
    {
        foreach (self::GAME_MODES as $group => $modes) {
            if (isset($modes[$mode])) {
                return $modes[$mode] . ' ' . (str_starts_with($group, 'Petit') ? 'PB' : 'GB');
            }
        }
        return $mode;
    }

    public static function allGameModes(): array
    {
        return array_merge(...array_values(array_map('array_keys', self::GAME_MODES)));
    }

    public function getGroupedBySeason(): array
    {
        $rows = $this->db->table('member_promotions p')
            ->select('p.*, m.last_name, m.first_name, m.frbb_license')
            ->join('members m', 'm.id = p.member_id', 'left')
            ->orderBy('p.season', 'DESC')
            ->orderBy("FIELD(p.type, 'promotion', 'reclassification', 'relegation')", '', false)
            ->orderBy('m.last_name', 'ASC')
            ->orderBy('m.first_name', 'ASC')
            ->get()->getResultObject();

        $grouped = [];
        foreach ($rows as $r) {
            $grouped[$r->season][] = $r;
        }
        return $grouped;
    }

    public function getBySeason(string $season): array
    {
        return $this->db->table('member_promotions p')
            ->select('p.*, m.last_name, m.first_name, m.gender, m.is_active, m.photo, m.show_photo, m.show_photo_members')
            ->join('members m', 'm.id = p.member_id', 'left')
            ->where('p.season', $season)
            ->orderBy('m.last_name', 'ASC')
            ->orderBy('m.first_name', 'ASC')
            ->get()->getResultObject();
    }

    /** Saisons ayant au moins une entrée, plus la saison en cours, de la plus récente à la plus ancienne. */
    public function getSeasons(): array
    {
        $seasons = array_column($this->db->query('SELECT DISTINCT season FROM member_promotions')->getResultArray(), 'season');
        $seasons[] = SAISON_EN_COURS;
        $seasons = array_unique($seasons);
        rsort($seasons);
        return $seasons;
    }

    public function getByMember(int $memberId): array
    {
        return $this->where('member_id', $memberId)
            ->orderBy('season', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();
    }
}
