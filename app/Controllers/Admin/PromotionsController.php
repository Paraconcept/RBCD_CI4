<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\FrbbCategoryModel;
use App\Models\MemberCategoryModel;
use App\Models\MemberPromotionModel;

class PromotionsController extends BaseController
{
    private MemberPromotionModel $model;

    public function __construct()
    {
        $this->model = new MemberPromotionModel();
    }

    public function index(): string
    {
        return view('admin/promotions/index', [
            'title'   => 'Promotions / Rétrogradations',
            'grouped' => $this->model->getGroupedBySeason(),
        ]);
    }

    public function create(): string
    {
        return view('admin/promotions/form', $this->formData(null) + ['title' => 'Nouvelle promotion / rétrogradation']);
    }

    public function store()
    {
        $data = $this->buildData();
        if ($data === null) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $this->model->insert($data);
        $synced = $this->syncMemberCategory($data);

        return redirect()->to(base_url('admin/promotions'))
                         ->with('success', 'Entrée enregistrée.' . ($synced ? ' La catégorie du joueur a été mise à jour.' : ''));
    }

    public function edit(int $id): string
    {
        $row = $this->model->find($id);
        if (!$row) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        return view('admin/promotions/form', $this->formData($row) + ['title' => 'Modifier l\'entrée']);
    }

    public function update(int $id)
    {
        if (!$this->model->find($id)) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();
        }

        $data = $this->buildData();
        if ($data === null) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $this->model->update($id, $data);
        $synced = $this->syncMemberCategory($data);

        return redirect()->to(base_url('admin/promotions'))
                         ->with('success', 'Entrée mise à jour.' . ($synced ? ' La catégorie du joueur a été mise à jour.' : ''));
    }

    public function delete(int $id)
    {
        $this->model->delete($id);

        return redirect()->to(base_url('admin/promotions'))->with('success', 'Entrée supprimée.');
    }

    private function formData(?object $row): array
    {
        $members = db_connect()->table('members')
            ->select('id, last_name, first_name, frbb_license, is_federated')
            ->where('is_active', 1)
            ->orderBy('last_name', 'ASC')
            ->orderBy('first_name', 'ASC')
            ->get()->getResultObject();

        // Un membre devenu inactif reste sélectionnable sur ses propres entrées
        if ($row && !in_array((int) $row->member_id, array_map(static fn ($m) => (int) $m->id, $members), true)) {
            $extra = db_connect()->table('members')->select('id, last_name, first_name, frbb_license, is_federated')
                ->where('id', $row->member_id)->get()->getRowObject();
            if ($extra) {
                $members[] = $extra;
            }
        }

        $currentCats = [];
        foreach (db_connect()->table('members_categories')->get()->getResultArray() as $c) {
            $currentCats[(int) $c['member_id']] = array_filter(
                array_intersect_key($c, array_flip(MemberPromotionModel::allGameModes())),
                static fn ($v) => $v !== null && $v !== ''
            );
        }

        $seasons = [];
        for ($y = ANNEE_1; $y >= 2010; $y--) {
            $seasons[] = $y . '-' . ($y + 1);
        }

        return [
            'row'         => $row,
            'members'     => $members,
            'seasons'     => $seasons,
            'catOptions'  => $this->categoryOptions(),
            'currentCats' => $currentCats,
        ];
    }

    /** Catégories par discipline : code + points à jouer, ex. ['B3PF' => [['val' => '2A', 'points' => 20], ...]]. */
    private function categoryOptions(): array
    {
        $opts = [];
        foreach ((new FrbbCategoryModel())->orderBy('id', 'ASC')->findAll() as $r) {
            $opts[$r->game_mode][] = ['val' => $r->categories, 'points' => (int) $r->points];
        }
        return $opts;
    }

    private function buildData(): ?array
    {
        $rules = [
            'member_id'    => 'required|is_natural_no_zero',
            'season'       => 'required|regex_match[/^\d{4}-\d{4}$/]',
            'type'         => 'required|in_list[' . implode(',', array_keys(MemberPromotionModel::TYPES)) . ']',
            'game_mode'    => 'required|in_list[' . implode(',', MemberPromotionModel::allGameModes()) . ']',
            'old_category' => 'required|max_length[20]',
            'new_category' => 'required|max_length[20]',
        ];
        $messages = [
            'member_id'    => ['required' => 'Choisissez un membre.', 'is_natural_no_zero' => 'Choisissez un membre.'],
            'season'       => ['required' => 'La saison est obligatoire.', 'regex_match' => 'Saison invalide.'],
            'type'         => ['required' => 'Choisissez le type.', 'in_list' => 'Type invalide.'],
            'game_mode'    => ['required' => 'Choisissez la discipline.', 'in_list' => 'Discipline invalide.'],
            'old_category' => ['required' => 'L\'ancienne catégorie est obligatoire.'],
            'new_category' => ['required' => 'La nouvelle catégorie est obligatoire.'],
        ];

        if (!$this->validate($rules, $messages)) {
            return null;
        }

        return [
            'member_id'    => (int) $this->request->getPost('member_id'),
            'season'       => $this->request->getPost('season'),
            'type'         => $this->request->getPost('type'),
            'game_mode'    => $this->request->getPost('game_mode'),
            'old_category' => trim($this->request->getPost('old_category')),
            'new_category' => trim($this->request->getPost('new_category')),
        ];
    }

    /**
     * Reporte la nouvelle catégorie sur la fiche du joueur, uniquement pour une entrée de la saison en cours
     * (ou ultérieure) : un oubli d'une saison passée ne doit pas écraser la catégorie actuelle.
     */
    private function syncMemberCategory(array $data): bool
    {
        if ($data['season'] < SAISON_EN_COURS) {
            return false;
        }

        $newer = $this->model->where('member_id', $data['member_id'])
            ->where('game_mode', $data['game_mode'])
            ->where('season >', $data['season'])
            ->countAllResults();
        if ($newer > 0) {
            return false;
        }

        (new MemberCategoryModel())->saveForMember($data['member_id'], [$data['game_mode'] => $data['new_category']]);
        return true;
    }
}
