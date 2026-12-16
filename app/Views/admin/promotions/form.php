<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>

<?php
use App\Models\MemberPromotionModel;

$isEdit = ($row !== null);
$type   = old('type', $row->type ?? 'promotion');
?>

<?php if (session()->getFlashdata('errors')): ?>
  <div class="alert alert-danger alert-dismissible fade show">
    <ul class="mb-0">
      <?php foreach ((array) session()->getFlashdata('errors') as $e): ?>
        <li><?= esc($e) ?></li>
      <?php endforeach; ?>
    </ul>
    <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
  </div>
<?php endif; ?>

<div class="card card-outline card-primary">
  <div class="card-header d-flex align-items-center">
    <h3 class="card-title mb-0">
      <i class="fas fa-sort-amount-up-alt mr-2"></i>
      <?= $isEdit ? 'Modifier l\'entrée' : 'Nouvelle promotion / rétrogradation' ?>
    </h3>
    <div class="ml-auto">
      <a href="<?= base_url('admin/promotions') ?>" class="btn btn-secondary btn-sm">
        <i class="fas fa-arrow-left mr-1"></i>Retour
      </a>
    </div>
  </div>

  <form method="post" action="<?= $isEdit ? base_url('admin/promotions/' . $row->id . '/update') : base_url('admin/promotions') ?>">
    <?= csrf_field() ?>

    <div class="card-body">
      <div class="row">

        <div class="col-md-6">
          <div class="form-group">
            <label for="member_id">Joueur <span class="text-danger">*</span></label>
            <select name="member_id" id="member_id" class="form-control" required>
              <option value="">— Sélectionnez un membre —</option>
              <?php foreach ($members as $m): ?>
                <option value="<?= $m->id ?>" <?= (int) old('member_id', $row->member_id ?? 0) === (int) $m->id ? 'selected' : '' ?>>
                  <?= esc(mb_strtoupper($m->last_name) . ' ' . $m->first_name) ?><?= $m->frbb_license ? ' (' . esc($m->frbb_license) . ')' : '' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="col-md-2">
          <div class="form-group">
            <label for="season">Saison <span class="text-danger">*</span></label>
            <select name="season" id="season" class="form-control" required>
              <?php foreach ($seasons as $s): ?>
                <option value="<?= $s ?>" <?= old('season', $row->season ?? SAISON_EN_COURS) === $s ? 'selected' : '' ?>><?= $s ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="col-md-4">
          <div class="form-group">
            <label>Type <span class="text-danger">*</span></label>
            <div class="mt-1">
              <div class="custom-control custom-radio custom-control-inline">
                <input type="radio" name="type" id="type_promotion" value="promotion" class="custom-control-input" <?= $type === 'promotion' ? 'checked' : '' ?>>
                <label class="custom-control-label text-success font-weight-bold" for="type_promotion"><i class="fas fa-arrow-up mr-1"></i>Promotion</label>
              </div>
              <div class="custom-control custom-radio custom-control-inline">
                <input type="radio" name="type" id="type_relegation" value="relegation" class="custom-control-input" <?= $type === 'relegation' ? 'checked' : '' ?>>
                <label class="custom-control-label text-danger font-weight-bold" for="type_relegation"><i class="fas fa-arrow-down mr-1"></i>Rétrogradation</label>
              </div>
              <div class="custom-control custom-radio custom-control-inline">
                <input type="radio" name="type" id="type_reclassification" value="reclassification" class="custom-control-input" <?= $type === 'reclassification' ? 'checked' : '' ?>>
                <label class="custom-control-label text-info font-weight-bold" for="type_reclassification"><i class="fas fa-exchange-alt mr-1"></i>Reclassement</label>
              </div>
            </div>
          </div>
        </div>

        <div class="col-md-4">
          <div class="form-group">
            <label for="game_mode">Discipline <span class="text-danger">*</span></label>
            <select name="game_mode" id="game_mode" class="form-control" required>
              <option value="">— Choisir —</option>
              <?php foreach (MemberPromotionModel::GAME_MODES as $group => $modes): ?>
                <optgroup label="<?= esc($group) ?>">
                  <?php foreach ($modes as $code => $label): ?>
                    <option value="<?= $code ?>" <?= old('game_mode', $row->game_mode ?? '') === $code ? 'selected' : '' ?>><?= esc($label) ?></option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endforeach; ?>
            </select>
            <small id="currentCatHint" class="form-text text-muted"></small>
          </div>
        </div>

        <div class="col-md-3">
          <div class="form-group">
            <label for="old_category">Ancienne catégorie <span class="text-danger">*</span></label>
            <select name="old_category" id="old_category" class="form-control" required></select>
          </div>
        </div>

        <div class="col-md-1 d-flex align-items-center justify-content-center" style="padding-top:12px;">
          <i class="fas fa-long-arrow-alt-right fa-2x text-muted"></i>
        </div>

        <div class="col-md-3">
          <div class="form-group">
            <label for="new_category">Nouvelle catégorie <span class="text-danger">*</span></label>
            <select name="new_category" id="new_category" class="form-control" required></select>
          </div>
        </div>

      </div>

      <p class="text-muted small mb-0">
        <i class="fas fa-info-circle mr-1"></i>
        Pour la saison en cours, la nouvelle catégorie est reportée automatiquement sur la fiche du joueur.
        Une entrée encodée pour une saison passée n'y touche pas.
      </p>
    </div>

    <div class="card-footer d-flex justify-content-between">
      <a href="<?= base_url('admin/promotions') ?>" class="btn btn-default"><i class="fas fa-arrow-left mr-1"></i>Retour</a>
      <button type="submit" class="btn btn-primary">
        <i class="fas fa-save mr-1"></i><?= $isEdit ? 'Enregistrer les modifications' : 'Enregistrer' ?>
      </button>
    </div>
  </form>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$(function () {
    $('#member_id').select2({ theme: 'bootstrap4', placeholder: '— Sélectionnez un membre —', width: '100%' });

    var catOptions  = <?= json_encode($catOptions, JSON_HEX_TAG) ?>;
    var currentCats = <?= json_encode((object) $currentCats, JSON_HEX_TAG) ?>;
    var oldSelected = <?= json_encode(old('old_category', $row->old_category ?? ''), JSON_HEX_TAG) ?>;
    var newSelected = <?= json_encode(old('new_category', $row->new_category ?? ''), JSON_HEX_TAG) ?>;
    var isEdit      = <?= $isEdit ? 'true' : 'false' ?>;

    function currentCat() {
        var cats = currentCats[$('#member_id').val()] || {};
        return cats[$('#game_mode').val()] || '';
    }

    function fill($select, mode, selected) {
        var opts = (catOptions[mode] || []).slice();
        // Garde une valeur enregistrée absente du barème actuel (ancien code)
        if (selected && !opts.some(function (o) { return o.val === selected; })) {
            opts.unshift({ val: selected, points: null });
        }
        var $s = $select.empty().append($('<option>', { value: '', text: mode ? '—' : '— Choisir une discipline —' }));
        opts.forEach(function (o) {
            $s.append($('<option>', { value: o.val, text: o.val + (o.points !== null ? ' — ' + o.points + ' pts' : ' (hors barème)'), selected: o.val === selected }));
        });
    }

    function refresh(keep) {
        var mode = $('#game_mode').val();
        var cur  = currentCat();
        $('#currentCatHint').text(cur ? 'Catégorie actuelle du joueur : ' + cur : '');
        fill($('#old_category'), mode, keep ? oldSelected : cur);
        fill($('#new_category'), mode, keep ? newSelected : '');
    }

    $('#game_mode').on('change', function () { refresh(false); });
    $('#member_id').on('change', function () {
        if ($('#game_mode').val()) {
            var cur = currentCat();
            $('#currentCatHint').text(cur ? 'Catégorie actuelle du joueur : ' + cur : '');
            if (cur && !isEdit) { fill($('#old_category'), $('#game_mode').val(), cur); }
        }
    });
    refresh(true);
});
</script>
<?= $this->endSection() ?>
