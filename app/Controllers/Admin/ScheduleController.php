<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\ScheduleEncounterModel;
use App\Models\ScheduleEncounterPlayerModel;
use App\Models\ScheduleArbitrageModel;
use App\Models\ScheduleBarDutyModel;
use App\Models\ScheduleMarqueurModel;
use App\Models\MemberModel;
use App\Models\ScheduleEventModel;

class ScheduleController extends BaseController
{
    private ScheduleEncounterModel       $encounters;
    private ScheduleEncounterPlayerModel $players;
    private ScheduleArbitrageModel       $arbitrage;
    private ScheduleBarDutyModel         $barDuties;
    private ScheduleMarqueurModel        $marqueurs;

    public function __construct()
    {
        $this->encounters = new ScheduleEncounterModel();
        $this->players    = new ScheduleEncounterPlayerModel();
        $this->arbitrage  = new ScheduleArbitrageModel();
        $this->barDuties  = new ScheduleBarDutyModel();
        $this->marqueurs  = new ScheduleMarqueurModel();
    }

    public function index(?string $week = null, ?string $year = null): string
    {
        $now  = new \DateTime();
        $week = $week ? (int) $week : (int) $now->format('W');
        $year = $year ? (int) $year : (int) $now->format('o');

        $weekDates   = $this->getWeekDates($week, $year);
        $encounters  = $this->encounters->getWeek($week, $year);
        $encounterIds = array_map(fn($e) => $e->id, $encounters);

        $playersByEncounter   = $this->getPlayersByEncounter($encounterIds);
        $arbitrageByEncounter = $this->arbitrage->getForEncounters($encounterIds);
        $marqueursByEncounter = $this->marqueurs->getForEncounters($encounterIds);
        $barByDate            = $this->barDuties->getForDates($weekDates);
        $eventsByDate         = (new ScheduleEventModel())->getForDates($weekDates);

        $byDate = [];
        foreach ($encounters as $enc) {
            $enc->players       = $playersByEncounter[$enc->id] ?? [];
            $enc->arbitrageRows = $arbitrageByEncounter[$enc->id] ?? [];
            $enc->marqueurRows  = $marqueursByEncounter[$enc->id] ?? [];
            $byDate[$enc->match_date][] = $enc;
        }

        $nav = $this->getPrevNextWeek($week, $year);

        $memberModel   = new MemberModel();
        $members       = $memberModel->where('is_active', 1)->where('is_federated', 1)->orderBy('last_name')->orderBy('first_name')->findAll();
        $allMembers    = $memberModel->where('is_active', 1)->orderBy('last_name')->orderBy('first_name')->findAll();

        return view('admin/schedule/index', [
            'title'       => 'Tableau des rencontres',
            'breadcrumbs' => [['title' => 'Tableau des rencontres']],
            'week'        => $week,
            'year'        => $year,
            'weekDates'   => $weekDates,
            'byDate'      => $byDate,
            'barByDate'   => $barByDate,
            'prev'        => $nav['prev'],
            'next'        => $nav['next'],
            'members'      => $members,
            'allMembers'   => $allMembers,
            'eventsByDate' => $eventsByDate,
            'eventColors'  => ScheduleEventModel::$colors,
        ]);
    }

    public function create(): string
    {
        return view('admin/schedule/form', [
            'title'       => 'Nouvelle rencontre',
            'breadcrumbs' => [
                ['title' => 'Tableau des rencontres', 'url' => base_url('admin/schedule')],
                ['title' => 'Nouvelle rencontre'],
            ],
            'encounter'       => null,
            'existingPlayers' => [],
            'members'         => (new MemberModel())->where('is_active', 1)->orderBy('last_name')->orderBy('first_name')->findAll(),
            'acOpponents'     => $this->getAutocompleteValues('opponent_name'),
            'acHomePlayers'   => $this->getAutocompleteValues('player_home_name'),
        ]);
    }

    public function store()
    {
        if (!$this->validateEncounterForm()) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $type            = $this->resolveEncounterType();
        $roundsCount     = $type === 'finale' ? max(1, min(8, (int) $this->request->getPost('rounds_count') ?: 3)) : 3;
        $requiresArb     = $type === 'finale' ? ($this->request->getPost('requires_arbitrage') ? 1 : 0) : 1;
        $requiresMrq     = $type === 'finale' ? ($this->request->getPost('requires_marquage')  ? 1 : 0) : 0;

        $encounterId = $this->encounters->insert([
            'encounter_type'      => $type,
            'rounds_count'        => $roundsCount,
            'requires_arbitrage'  => $requiresArb,
            'requires_marquage'   => $requiresMrq,
            'match_date'  => $this->request->getPost('match_date'),
            'match_time'  => $this->request->getPost('match_time'),
            'is_home'     => (int) $this->request->getPost('is_home'),
            'venue'       => $this->request->getPost('venue') ?: null,
            'competition' => $this->request->getPost('competition') ?? '',
            'notes'       => $this->request->getPost('notes') ?: null,
        ]);

        $this->savePlayers((int) $encounterId);

        $week = (int) (new \DateTime($this->request->getPost('match_date')))->format('W');
        $year = (int) (new \DateTime($this->request->getPost('match_date')))->format('o');

        return redirect()->to(base_url("admin/schedule/{$week}/{$year}"))->with('success', 'Rencontre créée avec succès.');
    }

    public function edit(int $id): string
    {
        $encounter = $this->encounters->getWithPlayers($id);
        if (!$encounter) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return view('admin/schedule/form', [
            'title'       => 'Modifier la rencontre',
            'breadcrumbs' => [
                ['title' => 'Tableau des rencontres', 'url' => base_url('admin/schedule')],
                ['title' => 'Modifier la rencontre'],
            ],
            'encounter'       => $encounter,
            'existingPlayers' => $encounter->players,
            'members'         => (new MemberModel())->where('is_active', 1)->orderBy('last_name')->orderBy('first_name')->findAll(),
            'acOpponents'     => $this->getAutocompleteValues('opponent_name'),
            'acHomePlayers'   => $this->getAutocompleteValues('player_home_name'),
        ]);
    }

    public function duplicate(int $id): string
    {
        $source = $this->encounters->getWithPlayers($id);
        if (!$source) {
            return redirect()->to(base_url('admin/schedule'));
        }

        return view('admin/schedule/form', [
            'title'       => 'Dupliquer la rencontre',
            'breadcrumbs' => [
                ['title' => 'Tableau des rencontres', 'url' => base_url('admin/schedule')],
                ['title' => 'Dupliquer la rencontre'],
            ],
            'encounter'       => null,
            'prefill'         => $source,
            'existingPlayers' => $source->players ?? [],
            'members'         => (new MemberModel())->where('is_active', 1)->orderBy('last_name')->orderBy('first_name')->findAll(),
            'acOpponents'     => $this->getAutocompleteValues('opponent_name'),
            'acHomePlayers'   => $this->getAutocompleteValues('player_home_name'),
        ]);
    }

    public function update(int $id)
    {
        $encounter = $this->encounters->find($id);
        if (!$encounter) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        if (!$this->validateEncounterForm()) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $type            = $this->resolveEncounterType();
        $roundsCount     = $type === 'finale' ? max(1, min(8, (int) $this->request->getPost('rounds_count') ?: 3)) : 3;
        $requiresArb     = $type === 'finale' ? ($this->request->getPost('requires_arbitrage') ? 1 : 0) : 1;
        $requiresMrq     = $type === 'finale' ? ($this->request->getPost('requires_marquage')  ? 1 : 0) : 0;

        $this->encounters->update($id, [
            'encounter_type'      => $type,
            'rounds_count'        => $roundsCount,
            'requires_arbitrage'  => $requiresArb,
            'requires_marquage'   => $requiresMrq,
            'match_date'  => $this->request->getPost('match_date'),
            'match_time'  => $this->request->getPost('match_time'),
            'is_home'     => (int) $this->request->getPost('is_home'),
            'venue'       => $this->request->getPost('venue') ?: null,
            'competition' => $this->request->getPost('competition') ?? '',
            'notes'       => $this->request->getPost('notes') ?: null,
        ]);

        $this->players->deleteByEncounter($id);
        $this->savePlayers($id);

        $week = (int) (new \DateTime($this->request->getPost('match_date')))->format('W');
        $year = (int) (new \DateTime($this->request->getPost('match_date')))->format('o');

        return redirect()->to(base_url("admin/schedule/{$week}/{$year}"))
                         ->with('success', 'Rencontre modifiée avec succès.');
    }

    public function delete(int $id)
    {
        $encounter = $this->encounters->find($id);
        if (!$encounter) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $week = (int) (new \DateTime($encounter->match_date))->format('W');
        $year = (int) (new \DateTime($encounter->match_date))->format('o');

        $this->encounters->delete($id);

        return redirect()->to(base_url("admin/schedule/{$week}/{$year}"))
                         ->with('success', 'Rencontre supprimée.');
    }

    public function designateReferee(int $encounterId)
    {
        $this->response->setHeader('Content-Type', 'application/json');

        $memberId = (int) $this->request->getPost('member_id');
        if (!$memberId) {
            return $this->response->setJSON(['success' => false, 'message' => 'Membre invalide.']);
        }

        $round    = max(0, min(255, (int) $this->request->getPost('round')));
        $existing = $this->arbitrage->where('encounter_id', $encounterId)
                                    ->where('member_id', $memberId)
                                    ->first();

        if ($existing) {
            $this->arbitrage->update($existing->id, [
                'round'           => $round,
                'assignment_type' => 'designated',
                'confirmed'       => 0,
                'confirmed_at'    => null,
            ]);
            $arbId = $existing->id;
        } else {
            $arbId = $this->arbitrage->insert([
                'encounter_id'    => $encounterId,
                'member_id'       => $memberId,
                'round'           => $round,
                'assignment_type' => 'designated',
                'confirmed'       => 0,
            ]);
        }

        $arb = $this->arbitrage->db
            ->table('schedule_arbitrage sa')
            ->select('sa.*, m.last_name, m.first_name')
            ->join('members m', 'm.id = sa.member_id')
            ->where('sa.id', $arbId)
            ->get()->getRowObject();

        $encounter = $this->encounters->find($encounterId);
        if ($encounter) {
            $dt = new \DateTime($encounter->match_date);
            $this->sendDesignationMail($memberId, 'Désignation comme arbitre', 'emails/arbitrage_confirmation', [
                'encounter' => $encounter,
                'round'     => $round,
                'boardUrl'  => base_url('tableau/' . (int) $dt->format('W') . '/' . (int) $dt->format('o')),
            ]);
        }

        return $this->response->setJSON([
            'success'     => true,
            'arb_id'      => $arbId,
            'name'        => $arb->last_name . ' ' . member_initials($arb->first_name),
            'round'       => $round,
            'type'        => 'designated',
            'confirmed'   => 0,
        ]);
    }

    private function sendDesignationMail(int $memberId, string $subject, string $view, array $data): void
    {
        $member = (new MemberModel())->find($memberId);
        if (!$member || !$member->email) {
            return;
        }

        $emailLib = \Config\Services::email();
        $emailLib->setTo($member->email);
        $emailLib->setSubject('RBC Disonais — ' . $subject);
        $emailLib->setMessage(view($view, ['member' => $member, 'designated' => true] + $data));
        $emailLib->send();
    }

    public function removeReferee(int $encounterId)
    {
        $this->response->setHeader('Content-Type', 'application/json');

        $arbId = (int) $this->request->getPost('arb_id');
        if ($arbId) {
            $row = $this->arbitrage->find($arbId);
            if ($row && $row->encounter_id == $encounterId) {
                $this->arbitrage->delete($arbId);
            }
        } else {
            // Fallback : normal match (1 seul arbitre)
            $existing = $this->arbitrage->where('encounter_id', $encounterId)->first();
            if ($existing) {
                $this->arbitrage->delete($existing->id);
            }
        }

        return $this->response->setJSON(['success' => true]);
    }

    public function designateMarqueur(int $encounterId)
    {
        $this->response->setHeader('Content-Type', 'application/json');

        $memberId = (int) $this->request->getPost('member_id');
        if (!$memberId) {
            return $this->response->setJSON(['success' => false, 'message' => 'Membre invalide.']);
        }

        $existing = $this->marqueurs->getUserSignup($encounterId, $memberId);
        if ($existing) {
            return $this->response->setJSON(['success' => false, 'message' => 'Ce membre est déjà inscrit comme marqueur.']);
        }

        $round = max(0, min(255, (int) $this->request->getPost('round')));

        $id = $this->marqueurs->insert([
            'encounter_id' => $encounterId,
            'member_id'    => $memberId,
            'round'        => $round,
        ]);

        $row = $this->marqueurs->db
            ->table('schedule_marqueurs sm')
            ->select('sm.*, m.last_name, m.first_name')
            ->join('members m', 'm.id = sm.member_id')
            ->where('sm.id', $id)
            ->get()->getRowObject();

        $encounter = $this->encounters->find($encounterId);
        if ($encounter) {
            $this->sendDesignationMail($memberId, 'Désignation comme marqueur', 'emails/marqueur_confirmation', [
                'encounter' => $encounter,
            ]);
        }

        return $this->response->setJSON([
            'success' => true,
            'mrq_id'  => $id,
            'name'    => $row->last_name . ' ' . member_initials($row->first_name),
            'round'   => $round,
        ]);
    }

    public function removeMarqueur(int $encounterId)
    {
        $this->response->setHeader('Content-Type', 'application/json');

        $mrqId = (int) $this->request->getPost('mrq_id');
        if ($mrqId) {
            $row = $this->marqueurs->find($mrqId);
            if ($row && $row->encounter_id == $encounterId) {
                $this->marqueurs->delete($mrqId);
            }
        }

        return $this->response->setJSON(['success' => true]);
    }

    public function assignBar()
    {
        $this->response->setHeader('Content-Type', 'application/json');

        $memberId = (int) $this->request->getPost('member_id');
        $date     = $this->request->getPost('duty_date');
        $period   = $this->request->getPost('period');

        if (!$memberId || !$date || !in_array($period, ['am', 'soir'])) {
            return $this->response->setJSON(['success' => false, 'message' => 'Données invalides.']);
        }

        if ($this->barDuties->isSlotTaken($date, $period)) {
            return $this->response->setJSON(['success' => false, 'message' => 'Ce créneau est déjà pris.']);
        }

        $id = $this->barDuties->insert([
            'duty_date' => $date,
            'period'    => $period,
            'member_id' => $memberId,
        ]);

        $member = \Config\Database::connect()
            ->table('members')->select('last_name, first_name')
            ->where('id', $memberId)->get()->getRowObject();

        $this->sendDesignationMail($memberId, 'Permanence au bar', 'emails/bar_confirmation', [
            'date'   => $date,
            'period' => $period,
        ]);

        return $this->response->setJSON([
            'success' => true,
            'id'      => $id,
            'name'    => $member->last_name . ' ' . member_initials($member->first_name),
        ]);
    }

    public function removeBar(int $id)
    {
        $this->response->setHeader('Content-Type', 'application/json');

        $duty = $this->barDuties->find($id);
        if ($duty) {
            $this->barDuties->delete($id);
        }

        return $this->response->setJSON(['success' => true]);
    }

    private function validateEncounterForm(): bool
    {
        return $this->validate([
            'match_date' => 'required|valid_date[Y-m-d]',
            'match_time' => 'required',
        ]);
    }

    private function resolveEncounterType(): string
    {
        $type = $this->request->getPost('encounter_type');
        return in_array($type, ['finale', 'cdr', 'intm'], true) ? $type : 'normal';
    }

    private function savePlayers(int $encounterId): void
    {
        $type = $this->resolveEncounterType();
        $now  = date('Y-m-d H:i:s');

        if (in_array($type, ['cdr', 'intm'], true)) {
            $teamHome = trim((string) $this->request->getPost('team_home'));
            $teamAway = trim((string) $this->request->getPost('team_away'));
            if ($teamHome !== '' || $teamAway !== '') {
                $this->players->insert([
                    'encounter_id'     => $encounterId,
                    'member_id'        => null,
                    'player_home_name' => $teamHome,
                    'opponent_name'    => $teamAway,
                    'created_at'       => $now,
                ]);
            }
            return;
        }

        $opponentNames = $this->request->getPost('opponent_name') ?? [];

        if ($type === 'finale') {
            $homeNames = $this->request->getPost('player_home_name') ?? [];
            foreach ($homeNames as $i => $homeName) {
                $homeName     = trim($homeName);
                $opponentName = trim($opponentNames[$i] ?? '');
                if ($homeName !== '') {
                    $this->players->insert([
                        'encounter_id'     => $encounterId,
                        'member_id'        => null,
                        'player_home_name' => $homeName,
                        'opponent_name'    => $opponentName,
                        'created_at'       => $now,
                    ]);
                }
            }
        } else {
            $memberIds = $this->request->getPost('member_id') ?? [];
            foreach ($memberIds as $i => $memberId) {
                $memberId     = (int) $memberId;
                $opponentName = trim($opponentNames[$i] ?? '');
                if ($memberId && $opponentName !== '') {
                    $this->players->insert([
                        'encounter_id'     => $encounterId,
                        'member_id'        => $memberId,
                        'player_home_name' => null,
                        'opponent_name'    => $opponentName,
                        'created_at'       => $now,
                    ]);
                }
            }
        }
    }

    private function getPlayersByEncounter(array $ids): array
    {
        if (empty($ids)) {
            return [];
        }

        $rows = \Config\Database::connect()
            ->table('schedule_encounter_players sep')
            ->select('sep.*, m.last_name, m.first_name')
            ->join('members m', 'm.id = sep.member_id', 'left')
            ->whereIn('sep.encounter_id', $ids)
            ->get()->getResultObject();

        $indexed = [];
        foreach ($rows as $row) {
            $indexed[$row->encounter_id][] = $row;
        }
        return $indexed;
    }

    private function getWeekDates(int $week, int $year): array
    {
        $dates = [];
        for ($day = 1; $day <= 7; $day++) {
            $dates[] = (new \DateTime())->setISODate($year, $week, $day)->format('Y-m-d');
        }
        return $dates;
    }

    private function getPrevNextWeek(int $week, int $year): array
    {
        $current  = (new \DateTime())->setISODate($year, $week, 1);
        $prevDate = (clone $current)->modify('-1 week');
        $nextDate = (clone $current)->modify('+1 week');

        return [
            'prev' => ['week' => (int) $prevDate->format('W'), 'year' => (int) $prevDate->format('o')],
            'next' => ['week' => (int) $nextDate->format('W'), 'year' => (int) $nextDate->format('o')],
        ];
    }

    private function getAdminUsersList(): array
    {
        return \Config\Database::connect()
            ->table('members m')
            ->select('m.id, m.last_name, m.first_name')
            ->join('admin_user_roles aur', 'aur.member_id = m.id')
            ->where('m.is_active', 1)
            ->groupBy('m.id')
            ->orderBy('m.last_name')->orderBy('m.first_name')
            ->get()->getResultObject();
    }

    private function getAutocompleteValues(string $column): array
    {
        $rows = \Config\Database::connect()
            ->table('schedule_encounter_players')
            ->select($column)
            ->where($column . ' IS NOT NULL')
            ->where($column . ' !=', '')
            ->distinct()
            ->orderBy($column, 'ASC')
            ->get()->getResultArray();

        return array_column($rows, $column);
    }
}
