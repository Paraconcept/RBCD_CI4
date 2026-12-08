<?php

namespace App\Controllers\Public;

use App\Controllers\BaseController;
use App\Libraries\MatchResultMailer;
use App\Libraries\SkittlesPoolMailer;
use App\Libraries\TeamRecapMailer;
use App\Libraries\MatchSheetPdf;
use App\Models\FrbbCategoryModel;
use App\Filters\ScoreboardDeviceFilter;
use App\Models\ScoreboardInningModel;
use App\Models\ScoreboardMatchModel;
use App\Models\ScoreboardPlayerModel;
use App\Models\ScoreboardSaladFigureModel;
use App\Models\ScoreboardSignatureModel;
use App\Models\ScoreboardSkittlesPoolModel;
use App\Models\ScoreboardSkittlesSignatureModel;
use App\Models\ScoreboardTableModel;
use App\Models\ScoreboardTeamEncounterModel;
use App\Models\ScoreboardTeamSignatureModel;
use App\Models\SiteSettingModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class ScoreboardController extends BaseController
{
    private ScoreboardMatchModel $matches;
    private ScoreboardTableModel $tables;
    private SiteSettingModel $settings;
    private ScoreboardSignatureModel $signatures;

    public function __construct()
    {
        $this->signatures = new ScoreboardSignatureModel();
        $this->matches  = new ScoreboardMatchModel();
        $this->tables   = new ScoreboardTableModel();
        $this->settings = new SiteSettingModel();
    }

    /** Un membre du comité connecté autorise ce Chromebook (ou la tablette du bar) : il garde l'accès après sa déconnexion. */
    public function authorizeDevice()
    {
        if (!ScoreboardDeviceFilter::isCommittee()) {
            return redirect()->to(base_url('/'));
        }
        $back = (string) $this->request->getPost('back');
        $back = str_starts_with($back, base_url('marquoir')) || str_starts_with($back, base_url('caisse')) ? $back : base_url('marquoir');
        $name = mb_substr(trim((string) $this->request->getPost('name')), 0, 60);
        if ($name === '') {
            return redirect()->to($back)->with('error', "Donnez un nom à l'appareil (ex. « Billard 3 »).");
        }
        if (ScoreboardDeviceFilter::device()) {
            return redirect()->to($back);
        }

        $response = redirect()->to($back)->with('success', 'Appareil « ' . $name . ' » autorisé : il garde l\'accès au marquoir après votre déconnexion.');
        ScoreboardDeviceFilter::authorize($response, $name, (int) session()->get('member_id') ?: null);

        return $response;
    }

    public function index()
    {
        // Un Chromebook qui connaît son billard s'y ouvre directement (?tous=1 pour voir la liste)
        if (!$this->request->getGet('tous') && ($own = $this->deviceTable())) {
            return redirect()->to(base_url('marquoir/billard/' . $own->id));
        }

        $tables = $this->tables->getActive();
        foreach ($tables as $t) {
            $t->live = $this->matches->getLiveForTable((int) $t->id);
        }

        return view('public/scoreboard/index', [
            'title'  => 'Marquoirs',
            'tables' => $tables,
        ]);
    }

    public function table(int $tableId)
    {
        $table = $this->findTable($tableId);

        $live = $this->matches->getLiveForTable($tableId);
        if ($live) {
            return redirect()->to(base_url('marquoir/match/' . $live->id));
        }

        $this->matches->purgeOldFriendlies();
        $lastFinished = $this->matches->getRecentForTable($tableId);

        $teamModel  = new ScoreboardTeamEncounterModel();
        $teamSigned = new ScoreboardTeamSignatureModel();
        $encounters = [];
        foreach ($teamModel->getToday() as $e) {
            $encounters[] = ['encounter' => $e, 'state' => $teamModel->closingState($e), 'signedAt' => $teamSigned->signedAt((int) $e->id),
                             'recap' => TeamRecapMailer::progress($e)];
        }

        $poolModel  = new ScoreboardSkittlesPoolModel();
        $poolSigned = new ScoreboardSkittlesSignatureModel();
        $pools      = [];
        foreach ($poolModel->getToday() as $p) {
            // Une poule par billard : celle d'un autre billard n'a rien à faire ici
            if ($p->table_id && (int) $p->table_id !== $tableId) {
                continue;
            }
            $pools[] = ['pool' => $p, 'sheet' => $poolModel->sheet($p), 'signedAt' => $poolSigned->signedAt((int) $p->id),
                        'mail' => SkittlesPoolMailer::progress($p)];
        }

        return view('public/scoreboard/table', [
            'title'        => $table->name,
            'pools'        => $pools,
            'table'        => $table,
            'startable'    => $this->matches->getStartableForTable($tableId),
            'upcoming'     => $this->matches->getUpcomingForTable($tableId),
            'lastFinished' => $lastFinished,
            'encounters'   => $encounters,
            'startWindow'  => $this->startWindow(),
            'deviceTable'  => $this->deviceTable(),
        ]);
    }

    /** « Ce Chromebook est le billard n° X » : retenu sur l'appareil pendant 5 ans. */
    public function rememberTable(int $tableId)
    {
        $table = $this->findTable($tableId);

        return redirect()->to(base_url('marquoir/billard/' . $table->id))
            ->setCookie(ScoreboardDeviceFilter::TABLE_COOKIE, (string) $table->id, 5 * 365 * 86400)
            ->with('success', 'Ce Chromebook est désormais « ' . $table->name . ' » : le marquoir s\'ouvrira directement ici.');
    }

    public function forgetTable()
    {
        return redirect()->to(base_url('marquoir?tous=1'))
            ->deleteCookie(ScoreboardDeviceFilter::TABLE_COOKIE)
            ->with('success', 'Ce Chromebook n\'est plus associé à un billard.');
    }

    private function deviceTable(): ?object
    {
        helper('cookie');
        $id = (int) get_cookie(ScoreboardDeviceFilter::TABLE_COOKIE);
        $table = $id > 0 ? $this->tables->find($id) : null;
        return $table && $table->is_active ? $table : null;
    }

    public function friendly(int $tableId, int $players = 2, bool $skittles = false): string
    {
        return view('public/scoreboard/friendly', [
            'title'    => $skittles ? 'Partie amicale aux 5 quilles' : ($players === 3 ? 'Partie amicale à 3' : 'Partie amicale'),
            'table'    => $this->findTable($tableId),
            'defaults' => $this->defaults(),
            'players'  => $players === 3 ? 3 : 2,
            'skittles' => $skittles,
        ]);
    }

    public function friendlyTrio(int $tableId): string
    {
        return $this->friendly($tableId, 3);
    }

    public function friendlySkittles(int $tableId): string
    {
        return $this->friendly($tableId, 2, true);
    }

    public function friendlySalad(int $tableId): string
    {
        return $this->saladForm($tableId, ScoreboardMatchModel::SALAD);
    }

    public function friendlySaladQuickPick(int $tableId): string
    {
        return $this->saladForm($tableId, ScoreboardMatchModel::SALAD_QP);
    }

    private function saladForm(int $tableId, string $discipline): string
    {
        return view('public/scoreboard/friendly_salad', [
            'title'      => 'Partie amicale à la ' . ScoreboardMatchModel::SALAD_LABELS[$discipline],
            'table'      => $this->findTable($tableId),
            'discipline' => $discipline,
            'figures'    => (new ScoreboardSaladFigureModel())->ordered(),
        ]);
    }

    /**
     * Enregistre une Salade : figures cochées (points de chaque joueur), joueurs, reprises inégales.
     * La liste des figures du club est mise à jour au passage (figures ajoutées ou retirées, derniers réglages).
     */
    public function friendlySaladStore(int $tableId)
    {
        $table = $this->findTable($tableId);
        $in    = $this->request->getPost();
        $disc  = (string) ($in['discipline'] ?? '');
        if (!isset(ScoreboardMatchModel::SALAD_LABELS[$disc])) {
            return redirect()->to(base_url('marquoir/billard/' . $tableId));
        }

        $model   = new ScoreboardSaladFigureModel();
        $equal   = !empty($in['equal_points']);
        $errors  = [];
        $figures = [];
        $saves   = [];
        $max     = ScoreboardSaladFigureModel::MAX_POINTS;
        $seen    = [];
        foreach (array_values((array) ($in['figures'] ?? [])) as $i => $r) {
            $existing = !empty($r['id']) ? $model->find((int) $r['id']) : null;
            if (!empty($r['delete'])) {
                if ($existing && !$existing->is_builtin) $saves[] = ['delete' => (int) $existing->id];
                continue;
            }
            $label = $existing ? $existing->label : mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($r['label'] ?? ''))), 0, 60);
            if ($label === '') continue;
            $lower = mb_strtolower($label, 'UTF-8');
            if (isset($seen[$lower])) {
                $errors[] = 'Le point « ' . $label . ' » existe déjà dans la liste.';
                continue;
            }
            $seen[$lower] = true;
            $p1     = (int) ($r['p1'] ?? 0);
            $p2     = $equal ? $p1 : (int) ($r['p2'] ?? 0);
            $active = !empty($r['active']);
            if ($active) {
                if ($p1 < 1 || $p1 > $max || $p2 < 1 || $p2 > $max) {
                    $errors[] = 'Point « ' . $label . ' » : les points doivent être compris entre 1 et ' . $max . '.';
                }
                $figures[] = ['label' => $label, 'p1' => $p1, 'p2' => $p2];
            }
            $saves[] = ['id' => $existing->id ?? null, 'label' => $label, 'active' => $active ? 1 : 0, 'sort_order' => $i + 1,
                        'p1_points' => max(1, min($max, $p1 ?: 3)), 'p2_points' => max(1, min($max, $p2 ?: 3))];
        }
        if (!$figures) {
            $errors[] = 'Activez au moins une figure.';
        } elseif (count($figures) > ScoreboardSaladFigureModel::MAX_ACTIVE) {
            $errors[] = ScoreboardSaladFigureModel::MAX_ACTIVE . ' figures au maximum.';
        }

        $in['players']     = 2;
        $in['format']      = $table->format ?? 'PB';
        $in['p1_distance'] = array_sum(array_column($figures, 'p1'));
        $in['p2_distance'] = array_sum(array_column($figures, 'p2'));
        [$data, $more] = ScoreboardMatchModel::dataFromInput($in);
        if ($errors = array_merge($errors, $more)) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        foreach ($saves as $row) {
            if (isset($row['delete'])) {
                $model->delete($row['delete']);
                continue;
            }
            $id = $row['id'];
            unset($row['id']);
            // Une figure ajoutée qui existe déjà (même nom) reprend sa ligne plutôt que de faire un doublon
            $id ??= $model->where('LOWER(label)', mb_strtolower($row['label'], 'UTF-8'))->first()->id ?? null;
            $id ? $model->update($id, $row) : $model->insert($row);
        }

        $data['type']          = 'friendly';
        $data['status']        = 'scheduled';
        $data['table_id']      = $tableId;
        $data['salad_figures'] = json_encode($figures, JSON_UNESCAPED_UNICODE);
        $id = $this->matches->insert($data);
        ScoreboardMatchModel::rememberExternalPlayers($data);

        return redirect()->to(base_url('marquoir/billard/' . $tableId . '/demarrer/' . $id));
    }

    public function friendlyStore(int $tableId)
    {
        $this->findTable($tableId);

        [$data, $errors] = ScoreboardMatchModel::dataFromInput($this->request->getPost());
        if ($errors) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        $data['type']     = 'friendly';
        $data['status']   = 'scheduled';
        // Réservé aux amicales : en officiel, c'est toujours l'arbitre qui lance le chrono.
        $data['shot_clock_auto_start'] = $data['shot_clock_enabled'] && $this->request->getPost('shot_clock_auto_start') ? 1 : 0;
        $data['table_id'] = $tableId;
        $id = $this->matches->insert($data);
        ScoreboardMatchModel::rememberExternalPlayers($data);

        return redirect()->to(base_url('marquoir/billard/' . $tableId . '/demarrer/' . $id));
    }

    public function start(int $tableId, int $matchId)
    {
        $table = $this->findTable($tableId);
        $match = $this->findMatch($matchId);
        if ($match->status !== 'scheduled') {
            return redirect()->to(base_url('marquoir/billard/' . $tableId));
        }
        if (ScoreboardMatchModel::isPendingPlacement($match)) {
            return redirect()->to(base_url('marquoir/billard/' . $tableId))
                             ->with('error', 'Match de classement : les joueurs seront connus à la fin de la poule.');
        }
        if ($tooEarly = $this->tooEarly($match, $tableId)) {
            return $tooEarly;
        }

        return view('public/scoreboard/start', [
            'title'         => 'Qui commence la partie ?',
            'trio'          => ScoreboardMatchModel::isTrio($match),
            'table'         => $table,
            'match'         => $match,
            'warmupMinutes' => (int) $this->settings->getSetting('scoreboard_warmup_minutes', 5),
        ]);
    }

    public function startPost(int $tableId, int $matchId)
    {
        $this->findTable($tableId);
        $match = $this->findMatch($matchId);

        if ($match->status !== 'scheduled') {
            return redirect()->to(base_url('marquoir/billard/' . $tableId));
        }
        if (ScoreboardMatchModel::isPendingPlacement($match)) {
            return redirect()->to(base_url('marquoir/billard/' . $tableId))
                             ->with('error', 'Match de classement : les joueurs seront connus à la fin de la poule.');
        }
        if ($tooEarly = $this->tooEarly($match, $tableId)) {
            return $tooEarly;
        }
        if ($this->matches->getLiveForTable($tableId)) {
            return redirect()->to(base_url('marquoir/billard/' . $tableId))
                             ->with('error', 'Une partie est déjà en cours sur ce billard.');
        }

        $order = [];
        if (ScoreboardMatchModel::isTrio($match)) {
            $order = explode(',', (string) $this->request->getPost('order'));
            if (!ScoreboardMatchModel::validOrder($order)) {
                return redirect()->to(base_url('marquoir/billard/' . $tableId . '/demarrer/' . $matchId));
            }
        }
        $starter = (int) $this->request->getPost('starting_player') === 2 ? 2 : 1;
        $this->matches->startWith($match, $starter, $tableId, $order);

        return redirect()->to(base_url('marquoir/match/' . $matchId));
    }

    public function display(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if (in_array($match->status, ['scheduled', 'cancelled'], true)) {
            return redirect()->to(base_url($match->table_id ? 'marquoir/billard/' . $match->table_id : 'marquoir'));
        }

        return view('public/scoreboard/display', [
            'title' => 'Marquoir',
            'match' => $match,
            'table' => $match->table_id ? $this->tables->find($match->table_id) : null,
            'state'  => $this->matches->stateFor($match),
            'signed'    => $this->signatures->isSigned((int) $match->id),
            'locked'    => $this->locked($match),
            'encounter' => $this->lastOfEncounter($match),
            'pool'      => $this->lastOfPool($match),
        ]);
    }

    public function swap(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if (ScoreboardMatchModel::isTrio($match)) {
            return $this->backToStart($matchId);
        }
        $this->matches->swapPlayers($match);

        return redirect()->to(base_url('marquoir/match/' . $matchId));
    }

    public function backToStart(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if (!$this->locked($match) && $match->table_id && $this->matches->backToStart($match)) {
            return redirect()->to(base_url('marquoir/billard/' . $match->table_id . '/demarrer/' . $matchId));
        }

        return redirect()->to(base_url('marquoir/match/' . $matchId));
    }

    /**
     * Amicale terminée : nouvelle partie avec les mêmes joueurs et les mêmes règles,
     * qui repasse par « Qui commence ? » (et l'échauffement).
     */
    public function rematch(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if ($match->type !== 'friendly' || $match->status !== 'finished') {
            return redirect()->to(base_url('marquoir/match/' . $matchId));
        }

        $copy = [
            'competition', 'discipline', 'format', 'innings_limit', 'unequal_innings', 'sets_to_win', 'salad_figures',
            'shot_clock_enabled', 'shot_clock_seconds', 'shot_clock_extensions', 'shot_clock_auto_start', 'created_by',
        ];
        foreach (ScoreboardMatchModel::playerKeys($match) as $p) {
            foreach (['member_id', 'last_name', 'first_name', 'club', 'license', 'category_id', 'category', 'average_min', 'distance'] as $f) {
                $copy[] = $p . '_' . $f;
            }
        }

        $data = ['type' => 'friendly', 'status' => 'scheduled', 'table_id' => $match->table_id];
        foreach ($copy as $f) {
            $data[$f] = $match->{$f};
        }
        $id = $this->matches->insert($data);

        return redirect()->to(base_url('marquoir/billard/' . $match->table_id . '/demarrer/' . $id));
    }

    /**
     * Rencontre officielle terminée : signature au doigt des deux joueurs et de l'arbitre,
     * reprises sur la feuille de match PDF. Facultative, et définitive une fois enregistrée.
     */
    public function sign(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if (!$this->signable($match)) {
            return redirect()->to(base_url('marquoir/match/' . $matchId));
        }

        return view('public/scoreboard/sign', [
            'title' => 'Signer la feuille de match',
            'match' => $match,
            'table' => $match->table_id ? $this->tables->find($match->table_id) : null,
        ]);
    }

    public function signPost(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if (!$this->signable($match)) {
            return redirect()->to(base_url('marquoir/match/' . $matchId));
        }

        $referee = trim(preg_replace('/\s+/', ' ', (string) $this->request->getPost('referee_name')));
        $data    = [
            'match_id'          => $matchId,
            'referee_name'      => mb_substr($referee, 0, 100),
            'p1_signature'      => (string) $this->request->getPost('p1_signature'),
            'p2_signature'      => (string) $this->request->getPost('p2_signature'),
            'referee_signature' => (string) $this->request->getPost('referee_signature'),
            'signed_at'         => ScoreboardMatchModel::now(),
        ];

        $errors = [];
        if ($referee === '') {
            $errors[] = "Le nom de l'arbitre est obligatoire.";
        }
        foreach (['p1_signature', 'p2_signature', 'referee_signature'] as $f) {
            if (!ScoreboardSignatureModel::isValidImage($data[$f])) {
                $errors[] = 'Les trois signatures sont obligatoires.';
                break;
            }
        }
        // Pas de withInput() : les images ne doivent pas transiter par la session (le formulaire les vérifie déjà)
        if ($errors) {
            return redirect()->to(base_url('marquoir/match/' . $matchId . '/signer'))->with('errors', $errors);
        }

        $this->signatures->insert($data);

        $back = redirect()->to(base_url($match->table_id ? 'marquoir/billard/' . $match->table_id : 'marquoir'));
        // La signature est acquise même si l'e-mail échoue : le DS peut renvoyer les résultats depuis l'admin
        $sent = MatchResultMailer::deliver($this->findMatch($matchId));
        if ($sent['error']) {
            return $back->with('error', "Feuille de match signée, mais l'envoi des résultats par e-mail a échoué : prévenez le directeur sportif.");
        }

        return $back->with('success', 'Feuille de match signée' . ($sent['sent'] ? ' et résultats envoyés par e-mail.' : '.'));
    }

    /** Feuille de match à imprimer au marquoir pour un joueur : uniquement une feuille signée, donc définitive. */
    public function pdf(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if ($match->type !== 'official' || ScoreboardMatchModel::isTrio($match) || !$this->signatures->isSigned((int) $match->id)) {
            throw PageNotFoundException::forPageNotFound();
        }
        [$pdf, $filename] = MatchSheetPdf::render($match);

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $filename . '"')
            ->setBody($pdf);
    }

    private function signable(object $match): bool
    {
        return $match->type === 'official' && $match->status === 'finished' && $match->signature_required
            && !ScoreboardMatchModel::isTrio($match) && !$this->locked($match);
    }

    /** Feuille de match signée, rencontre d'équipe ou poule 5 quilles clôturée (feuille récapitulative signée) : résultat définitif. */
    private function locked(object $match): bool
    {
        return $this->signatures->isSigned((int) $match->id)
            || (new ScoreboardTeamSignatureModel())->isSigned($match->team_encounter_id ? (int) $match->team_encounter_id : null)
            || (new ScoreboardSkittlesSignatureModel())->isSigned($match->skittles_pool_id ? (int) $match->skittles_pool_id : null);
    }

    /** Poule 5 quilles dont les deux autres matchs sont terminés : celui-ci est le dernier. */
    private function lastOfPool(object $match): ?object
    {
        if (!$match->skittles_pool_id) {
            return null;
        }
        $model = new ScoreboardSkittlesPoolModel();
        $pool  = $model->find((int) $match->skittles_pool_id);
        if (!$pool) {
            return null;
        }
        foreach ($model->getMatches((int) $pool->id) as $m) {
            if ((int) $m->id !== (int) $match->id && $m->status !== 'finished') {
                return null;
            }
        }
        return $pool;
    }

    /** Rencontre d'équipe dont tous les autres matchs sont terminés (et signés si demandé) : celui-ci est le dernier. */
    private function lastOfEncounter(object $match): ?object
    {
        if (!$match->team_encounter_id) {
            return null;
        }
        $teams     = new ScoreboardTeamEncounterModel();
        $encounter = $teams->find((int) $match->team_encounter_id);
        if (!$encounter) {
            return null;
        }
        foreach ($teams->closingState($encounter)['matches'] as $item) {
            if ((int) $item['match']->id !== (int) $match->id && !in_array($item['state'], ['signed', 'done', 'forfeit'], true)) {
                return null;
            }
        }
        return $encounter;
    }

    /**
     * Correction des joueurs ou des points d'une partie en cours, sans perdre les reprises jouées.
     */
    public function edit(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if (!in_array($match->status, ['live', 'finished'], true) || $this->locked($match)) {
            return redirect()->to(base_url('marquoir/match/' . $matchId));
        }

        return view('public/scoreboard/edit', [
            'title'      => 'Modifier la partie en cours',
            'match'      => $match,
            'table'      => $match->table_id ? $this->tables->find($match->table_id) : null,
            'categories' => (new FrbbCategoryModel())->forScoreboard(),
            'scored'     => $this->matches->pointsInPlay($match),
        ]);
    }

    public function update(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if (!in_array($match->status, ['live', 'finished'], true) || $this->locked($match)) {
            return redirect()->to(base_url('marquoir/match/' . $matchId));
        }

        // Discipline, format et règles restent ceux de la partie : seuls joueurs, points et limite changent
        $in = array_merge($this->request->getPost(), [
            'discipline'            => $match->discipline,
            'format'                => $match->format,
            'sets_enabled'          => ScoreboardMatchModel::isSets($match) ? 1 : 0,
            'sets_to_win'           => $match->sets_to_win,
            'unequal_innings'       => $match->unequal_innings,
            'shot_clock_enabled'    => $match->shot_clock_enabled,
            'shot_clock_seconds'    => $match->shot_clock_seconds,
            'shot_clock_extensions' => $match->shot_clock_extensions,
            'table_id'              => $match->table_id,
            'players'               => ScoreboardMatchModel::playerCount($match),
        ]);
        [$data, $errors] = ScoreboardMatchModel::dataFromInput($in);

        $scored = $this->matches->pointsInPlay($match);
        foreach (ScoreboardMatchModel::playerNumbers($match) as $n) {
            if ($data['p' . $n . '_distance'] < $scored[$n]) {
                $errors[] = 'Le joueur ' . $n . ' a déjà ' . $scored[$n] . ' points : ses points à réaliser ne peuvent pas être inférieurs.';
            }
        }
        $played = max(array_map(static fn (string $p): int => (int) $match->{$p . '_innings'}, ScoreboardMatchModel::playerKeys($match)));
        if ($data['innings_limit'] !== null && $data['innings_limit'] < $played) {
            $errors[] = $played . ' reprises sont déjà jouées : la limite ne peut pas être inférieure.';
        }
        if ($errors) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        $update = [];
        foreach (ScoreboardMatchModel::playerKeys($match) as $p) {
            foreach (['member_id', 'last_name', 'first_name', 'club', 'license', 'distance', 'category_id', 'category', 'average_min'] as $f) {
                $update[$p . '_' . $f] = $data[$p . '_' . $f];
            }
        }
        if (!ScoreboardMatchModel::isSets($match) && !ScoreboardMatchModel::isSkittles($match)) {
            $update['innings_limit'] = $data['innings_limit'];
        }
        if ($match->type === 'official' && !ScoreboardMatchModel::isTrio($match)) {
            $update['signature_required'] = $this->request->getPost('signature_required') ? 1 : 0;
        }
        if ($match->status === 'finished' && ScoreboardMatchModel::isTrio($match)) {
            $after = (object) array_merge((array) $match, $update);
            $first = array_keys(ScoreboardMatchModel::storedRanking($after), 1, true);
            $update['winner'] = count($first) === 1 ? $first[0] : 0;
        } elseif ($match->status === 'finished' && !ScoreboardMatchModel::isSets($match)) {
            $after = (object) array_merge((array) $match, $update);
            $update['winner'] = ScoreboardMatchModel::winnerOf($after, (int) $match->p1_points, (int) $match->p1_innings, (int) $match->p2_points, (int) $match->p2_innings);
        }
        $this->matches->update($matchId, $update);
        ScoreboardMatchModel::rememberExternalPlayers($data);

        return redirect()->to(base_url('marquoir/match/' . $matchId));
    }

    public function cancel(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if ($this->locked($match)) {
            return redirect()->to(base_url('marquoir/match/' . $matchId));
        }
        $this->matches->resetOrCancel($match);

        return redirect()->to(base_url($match->table_id ? 'marquoir/billard/' . $match->table_id : 'marquoir'))
                         ->with('success', 'Partie annulée.');
    }

    public function searchPlayers()
    {
        // Les adresses e-mail restent dans l'admin : les marquoirs n'en ont pas besoin
        $found = array_map(static function (array $p) { unset($p['email']); return $p; },
                           (new ScoreboardPlayerModel())->search((string) $this->request->getGet('q')));
        return $this->response->setJSON($found);
    }

    public function state(int $matchId)
    {
        return $this->response->setJSON($this->matches->stateFor($this->findMatch($matchId)));
    }

    public function saveState(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if (!in_array($match->status, ['live', 'finished'], true)) {
            return $this->response->setStatusCode(409)->setJSON(['error' => 'Partie non démarrée ou annulée']);
        }
        if ($this->locked($match)) {
            return $this->response->setStatusCode(409)->setJSON(['error' => 'Feuille de match signée']);
        }

        $rev = $this->matches->applyState($match, (array) $this->request->getJSON(true));

        return $this->response->setJSON(['rev' => $rev]);
    }

    /**
     * État de l'envoi de la feuille de match (et de la feuille récapitulative) pour l'écran de résultat.
     * L'appel déclenche aussi l'envoi automatique quand il est dû : l'écran de résultat l'interroge jusqu'à l'envoi.
     */
    public function mailStatus(int $matchId)
    {
        $match = $this->findMatch($matchId);
        if (MatchResultMailer::due($match)) {
            MatchResultMailer::deliver($match);
            $match = $this->findMatch($matchId);
        }
        $encounter = $match->team_encounter_id ? (new ScoreboardTeamEncounterModel())->find((int) $match->team_encounter_id) : null;
        if ($encounter && TeamRecapMailer::due($encounter)) {
            TeamRecapMailer::deliver($encounter);
            $encounter = (new ScoreboardTeamEncounterModel())->find((int) $encounter->id);
        }

        $recap = $encounter ? TeamRecapMailer::progress($encounter) + ['code' => $encounter->code] : null;
        $pool  = $match->skittles_pool_id ? (new ScoreboardSkittlesPoolModel())->find((int) $match->skittles_pool_id) : null;
        if ($pool) {
            if (SkittlesPoolMailer::due($pool)) {
                SkittlesPoolMailer::deliver($pool);
                $pool = (new ScoreboardSkittlesPoolModel())->find((int) $pool->id);
            }
            $recap = SkittlesPoolMailer::progress($pool) + ['code' => '— ' . $pool->name, 'detail' => 'Au responsable régional 5 quilles et au DS du club'
                . (SkittlesPoolMailer::playerEmails($pool) ? ', ainsi qu\'aux joueurs cochés.' : '.')];
        }

        return $this->response->setJSON([
            // Poule 5 quilles : pas de feuille de match individuelle, seulement la feuille récapitulative
            'sheet' => $match->type === 'official' && !$pool ? MatchResultMailer::status($match) : null,
            'recap' => $recap,
        ]);
    }

    /** Envois automatiques en retard (Chromebook fermé avant l'envoi, signature jamais faite) : appelé par la page du billard. */
    public function sendPending()
    {
        MatchResultMailer::sendPending();

        return $this->response->setJSON(['ok' => true]);
    }

    private function startWindow(): int
    {
        return (int) $this->settings->getSetting('scoreboard_start_window_minutes', 60);
    }

    /**
     * Empêche de démarrer une rencontre programmée trop tôt (ex. un joueur qui s'entraîne l'après-midi).
     */
    private function tooEarly(object $match, int $tableId)
    {
        if (ScoreboardMatchModel::canStartNow($match, $this->startWindow())) {
            return null;
        }

        $from = ScoreboardMatchModel::startAllowedAt($match, $this->startWindow());
        $when = date('Y-m-d', $from) === ScoreboardMatchModel::now('Y-m-d') ? 'de ' . date('H:i', $from) : 'du ' . date('d/m/Y à H:i', $from);

        return redirect()->to(base_url('marquoir/billard/' . $tableId))
                         ->with('error', "Cette rencontre ne pourra être démarrée qu'à partir " . $when . '.');
    }

    private function defaults(): array
    {
        return [
            'shot_clock_seconds'    => (int) $this->settings->getSetting('scoreboard_shot_clock_seconds', 40),
            'shot_clock_extensions' => (int) $this->settings->getSetting('scoreboard_shot_clock_extensions', 3),
            'innings_limit_3c'   => (int) $this->settings->getSetting('scoreboard_innings_limit_3c', 60),
            'set_points'         => ScoreboardMatchModel::DEFAULT_SET_POINTS,
            'sets_to_win'        => ScoreboardMatchModel::DEFAULT_SETS_TO_WIN,
        ];
    }

    private function findTable(int $id): object
    {
        $table = $this->tables->find($id);
        if (!$table || !$table->is_active) {
            throw PageNotFoundException::forPageNotFound('Billard introuvable');
        }
        return $table;
    }

    private function findMatch(int $id): object
    {
        $match = $this->matches->withTable()->find($id);
        if (!$match) {
            throw PageNotFoundException::forPageNotFound('Partie introuvable');
        }
        return $match;
    }
}
