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
        'promotion'      => 'Promotion',
        'retrogradation' => 'Rétrogradation',
        'reclassement'   => 'Reclassement',
    ];

    public const ICONS = [
        'promotion'      => 'fa-arrow-up',
        'retrogradation' => 'fa-arrow-down',
        'reclassement'   => 'fa-exchange-alt',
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

    /** Ex. « 3 Bandes PB », ou en version longue « 3 Bandes — Petit billard ». */
    public static function gameModeLabel(string $mode, bool $long = false): string
    {
        foreach (self::GAME_MODES as $group => $modes) {
            if (isset($modes[$mode])) {
                $small = str_starts_with($group, 'Petit');
                return $modes[$mode] . ($long ? ' — ' . ($small ? 'Petit billard' : 'Grand billard') : ' ' . ($small ? 'PB' : 'GB'));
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
            ->select('p.*, m.last_name, m.first_name, m.frbb_license, m.is_active, m.photo, m.show_photo, m.show_photo_members')
            ->join('members m', 'm.id = p.member_id', 'left')
            ->orderBy('p.season', 'DESC')
            ->orderBy("FIELD(p.type, 'promotion', 'reclassement', 'retrogradation')", '', false)
            ->orderBy('m.last_name', 'ASC')
            ->orderBy('m.first_name', 'ASC')
            ->get()->getResultObject();

        $grouped = [];
        foreach ($rows as $r) {
            $grouped[$r->season][] = $r;
        }
        return $grouped;
    }

    /** Entrées d'une saison groupées par joueur (ordre alphabétique), puis dans l'ordre de la légende publique. */
    public function getBySeason(string $season): array
    {
        return $this->db->table('member_promotions p')
            ->select('p.*, m.last_name, m.first_name, m.frbb_license, m.is_active, m.photo, m.show_photo, m.show_photo_members')
            ->join('members m', 'm.id = p.member_id', 'left')
            ->where('p.season', $season)
            ->orderBy('m.last_name', 'ASC')
            ->orderBy('m.first_name', 'ASC')
            ->orderBy('p.member_id', 'ASC')
            ->orderBy("FIELD(p.type, 'promotion', 'retrogradation', 'reclassement')", '', false)
            ->orderBy('p.game_mode', 'ASC')
            ->get()->getResultObject();
    }

    public function getGroupedBySeasonPublic(): array
    {
        $grouped = [];
        foreach (array_column($this->db->query('SELECT DISTINCT season FROM member_promotions ORDER BY season DESC')->getResultArray(), 'season') as $season) {
            $grouped[$season] = $this->getBySeason($season);
        }
        return $grouped;
    }

    public function getByMember(int $memberId): array
    {
        return $this->where('member_id', $memberId)
            ->orderBy('season', 'DESC')
            ->orderBy('id', 'DESC')
            ->findAll();
    }
}
