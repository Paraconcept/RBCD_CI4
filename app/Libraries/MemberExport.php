<?php

namespace App\Libraries;

use App\Models\MemberClubFeeModel;

class MemberExport
{
    public const STATUSES = ['active' => 'Actifs', 'inactive' => 'Inactifs', 'all' => 'Tous'];

    public const FLAGS = [
        'is_federated' => 'Fédérés',
        'is_junior'    => 'Juniors',
        'is_supporter' => 'Sympathisants',
        'is_school'    => 'École de billard',
    ];

    public const DEFAULT_FIELDS = ['last_name', 'first_name', 'mobile', 'email'];

    private int $year;
    private int $season;

    public function __construct(?int $year = null)
    {
        $this->year   = $year ?? (int) date('Y');
        $this->season = MemberClubFeeModel::frbbSeasonFor($this->year);
    }

    public function year(): int
    {
        return $this->year;
    }

    public function season(): int
    {
        return $this->season;
    }

    /**
     * Ordre fixe des colonnes : c'est cet ordre-ci qui est utilisé à l'export,
     * quel que soit l'ordre de coche dans le formulaire.
     */
    public function groups(): array
    {
        $s = $this->season . '-' . ($this->season + 1);
        $y = $this->year;

        return [
            'Identité' => [
                'last_name'  => 'Nom',
                'first_name' => 'Prénom',
                'gender'     => 'Genre',
                'birth_date' => 'Date de naissance',
                'reg_nat'    => 'N° national',
            ],
            'Coordonnées' => [
                'address'     => 'Adresse',
                'postal_code' => 'Code postal',
                'city'        => 'Localité',
                'phone'       => 'Téléphone',
                'mobile'      => 'GSM',
                'email'       => 'E-mail',
            ],
            'Club' => [
                'frbb_license' => 'Licence FRBB',
                'is_federated' => 'Fédéré',
                'is_junior'    => 'Junior',
                'is_supporter' => 'Sympathisant',
                'is_school'    => 'École',
                'is_active'    => 'Actif',
                'committee'    => 'Fonction au comité',
            ],
            'Cotisations' => [
                'frbb_paid'         => "FRBB {$s} payé",
                'frbb_paid_date'    => "Date FRBB {$s}",
                'rbcd_h1_paid'      => "RBCD 1 {$y} payé",
                'rbcd_h1_paid_date' => "Date RBCD 1 {$y}",
                'rbcd_h2_paid'      => "RBCD 2 {$y} payé",
                'rbcd_h2_paid_date' => "Date RBCD 2 {$y}",
                'forfait_h1'        => "Effectif 1 {$y}",
                'forfait_h2'        => "Effectif 2 {$y}",
            ],
        ];
    }

    public function fields(): array
    {
        return array_merge(...array_values($this->groups()));
    }

    /** Ne garde que les clés connues, dans l'ordre fixe. */
    public function sanitize(array $requested): array
    {
        return array_values(array_filter(array_keys($this->fields()), fn($k) => in_array($k, $requested, true)));
    }

    public function headers(array $keys): array
    {
        $all = $this->fields();
        return array_map(fn($k) => $all[$k], $keys);
    }

    public function rows(array $keys, string $status, array $flags): array
    {
        $db = \Config\Database::connect();

        $builder = $db->table('members m')
            ->select('m.*')
            ->select('p.frbb_paid, p.frbb_paid_date')
            ->select('f.rbcd_h1_paid, f.rbcd_h1_paid_date, f.rbcd_h2_paid, f.rbcd_h2_paid_date')
            ->select('f.forfait_h1_choice, f.forfait_h1_paid, f.forfait_h1_paid_date')
            ->select('f.forfait_h2_choice, f.forfait_h2_paid, f.forfait_h2_paid_date')
            ->join('member_payments p', 'p.member_id = m.id AND p.year = ' . $this->season, 'left')
            ->join('member_club_fees f', 'f.member_id = m.id AND f.year = ' . $this->year, 'left')
            ->orderBy('m.last_name', 'ASC')
            ->orderBy('m.first_name', 'ASC');

        if ($status === 'active') {
            $builder->where('m.is_active', 1);
        } elseif ($status === 'inactive') {
            $builder->where('m.is_active', 0);
        }

        $flags = array_intersect($flags, array_keys(self::FLAGS));
        if ($flags) {
            $builder->groupStart();
            foreach ($flags as $flag) {
                $builder->orWhere('m.' . $flag, 1);
            }
            $builder->groupEnd();
        }

        $members = $builder->get()->getResultObject();

        $committee = [];
        if (in_array('committee', $keys, true)) {
            $roles = $db->table('admin_user_roles')
                ->select('member_id, GROUP_CONCAT(role ORDER BY sort_order SEPARATOR ", ") AS roles')
                ->groupBy('member_id')
                ->get()->getResultObject();
            foreach ($roles as $r) {
                $committee[(int) $r->member_id] = $r->roles;
            }
        }

        $out = [];
        foreach ($members as $m) {
            $line = [];
            foreach ($keys as $k) {
                $line[] = $this->format($k, $m, $committee);
            }
            $out[] = $line;
        }

        return $out;
    }

    private function format(string $key, object $m, array $committee): string
    {
        $yn   = fn($v) => $v ? 'Oui' : 'Non';
        $date = fn($v) => $v ? date('d/m/Y', strtotime($v)) : '';
        $forfait = function (string $h) use ($m, $date): string {
            if ($m->{"forfait_{$h}_choice"} === null || !$m->{"forfait_{$h}_choice"}) {
                return '';
            }
            return $m->{"forfait_{$h}_paid"}
                ? 'Payé ' . $date($m->{"forfait_{$h}_paid_date"})
                : 'Non payé';
        };

        return match ($key) {
            'last_name'  => mb_strtoupper((string) $m->last_name),
            'city'       => mb_strtoupper((string) $m->city),
            'birth_date' => $date($m->birth_date),
            'is_federated', 'is_junior', 'is_supporter', 'is_school', 'is_active' => $yn($m->$key),
            'committee'  => $committee[(int) $m->id] ?? '',
            'frbb_paid', 'rbcd_h1_paid', 'rbcd_h2_paid' => $m->$key === null ? '' : $yn($m->$key),
            'frbb_paid_date', 'rbcd_h1_paid_date', 'rbcd_h2_paid_date' => $date($m->$key),
            'forfait_h1' => trim($forfait('h1')),
            'forfait_h2' => trim($forfait('h2')),
            default      => (string) ($m->$key ?? ''),
        };
    }
}
