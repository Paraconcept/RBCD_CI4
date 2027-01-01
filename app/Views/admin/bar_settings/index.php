<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>
<?php use App\Models\BarServiceModel;
use App\Models\BarTicketModel; ?>

<?php if (session()->getFlashdata('warning')): ?>
<div class="alert alert-warning" style="max-width:760px"><i class="icon fas fa-exclamation-triangle"></i> <?= esc(session()->getFlashdata('warning')) ?></div>
<?php endif; ?>

<div class="card card-outline card-primary" style="max-width:760px">
  <div class="card-header d-flex align-items-center">
    <h3 class="card-title"><i class="fas fa-hashtag mr-2"></i>Numérotation des tickets</h3>
    <div class="ml-auto"><a href="<?= base_url('caisse') ?>" target="_blank" class="btn btn-sm btn-outline-primary"><i class="fas fa-cash-register mr-1"></i>Ouvrir la caisse</a></div>
  </div>
  <div class="card-body">
    <p class="text-muted">
      Pour continuer la numérotation des tickets papier, indiquez le numéro que doit porter le <b>premier ticket</b> de la caisse.
      Les numéros se suivent ensuite sans trou et <b>repartent à 0001 chaque 1er janvier</b>. Un numéro déjà utilisé n'est jamais réattribué : si vous indiquez un numéro
      plus petit que le dernier ticket, la caisse continue simplement après celui-ci.
    </p>

    <table class="table table-sm table-bordered mb-4" style="max-width:420px">
      <tbody>
        <tr><th class="bg-light" style="width:60%">Dernier ticket de <?= $year ?></th><td class="text-right"><?= $last ? 'n° ' . BarTicketModel::formatNumber($last) : '<span class="text-muted">aucun</span>' ?></td></tr>
        <tr><th class="bg-light">Prochain ticket</th><td class="text-right"><b class="text-primary" style="font-size:1.15rem">n° <?= BarTicketModel::formatNumber($next) ?></b></td></tr>
      </tbody>
    </table>

    <form method="post" action="<?= base_url('admin/caisse/parametres') ?>" class="form-inline">
      <?= csrf_field() ?>
      <label for="ticket_start" class="mr-2 font-weight-bold">Numéro du premier ticket</label>
      <input type="text" inputmode="numeric" pattern="[0-9]{1,8}" maxlength="8" name="ticket_start" id="ticket_start" class="form-control mr-2 text-right" style="width:150px"
             value="<?= esc(old('ticket_start', BarTicketModel::formatNumber((int) $start))) ?>" title="Un nombre entier, par exemple 0001" required>
      <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i>Enregistrer</button>
    </form>
    <small class="text-muted d-block mt-2">Le changement vaut pour l'année <?= $year ?> seulement, dès le prochain ticket créé à la caisse, même pendant un service en cours.</small>
  </div>
</div>

<div class="card card-outline card-primary" style="max-width:760px">
  <div class="card-header">
    <h3 class="card-title"><i class="fas fa-undo mr-2"></i>Début d'année</h3>
  </div>
  <div class="card-body">
    <p class="text-muted">
      Remet le numéro du premier ticket de <?= $year ?> à <b>0001</b>. Aucune vente n'est effacée : si des tickets <?= $year ?> existent déjà,
      leurs numéros ne sont pas réattribués et la caisse continue après le dernier.
    </p>
    <form method="post" action="<?= base_url('admin/caisse/parametres') ?>"
          onsubmit="return confirm('Remettre le numéro du premier ticket de <?= $year ?> à 0001 ?')">
      <?= csrf_field() ?>
      <input type="hidden" name="ticket_start" value="1">
      <button type="submit" class="btn btn-primary"><i class="fas fa-undo mr-1"></i>Remettre à 0001</button>
    </form>
  </div>
</div>

<div class="card card-outline card-primary" style="max-width:760px">
  <div class="card-header">
    <h3 class="card-title"><i class="fas fa-coins mr-2"></i>Fond de caisse</h3>
  </div>
  <div class="card-body">
    <p class="text-muted">
      Montant qui reste dans la caisse d'un service à l'autre. Le barman le compte à l'ouverture et à la clôture ;
      la caisse, le récapitulatif et la liste des services signalent en orange tout montant différent.
    </p>
    <form method="post" action="<?= base_url('admin/caisse/parametres/fond') ?>" class="form-inline">
      <?= csrf_field() ?>
      <label for="opening_float" class="mr-2 font-weight-bold">Fond de caisse attendu</label>
      <div class="input-group mr-2" style="width:170px">
        <input type="number" min="0" max="<?= (int) BarServiceModel::MAX_FLOAT ?>" step="0.01" name="opening_float" id="opening_float" class="form-control text-right"
               value="<?= esc(old('opening_float', number_format($float, 2, '.', ''))) ?>" required>
        <div class="input-group-append"><span class="input-group-text">€</span></div>
      </div>
      <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i>Enregistrer</button>
    </form>
    <small class="text-muted d-block mt-2">
      Le nouveau montant vaut à partir du prochain service ouvert<?= $openService ? ' : le service en cours (' . esc($openService->envelope_code) . ') garde ' . number_format(BarServiceModel::expectedFloat($openService), 2, ',', ' ') . ' €' : '' ?>.
      Pensez à ajuster le contenu réel de la caisse en même temps. La tablette tient compte du changement au prochain rechargement de la caisse.
    </small>
  </div>
</div>

<div class="card card-outline card-primary" style="max-width:760px">
  <div class="card-header">
    <h3 class="card-title"><i class="fas fa-image mr-2"></i>Photos des produits</h3>
  </div>
  <div class="card-body">
    <p class="text-muted">
      Chaque touche de la caisse peut montrer la photo du produit à droite du nom et du prix. Les photos se gèrent dans
      <a href="<?= base_url('admin/caisse/catalogue') ?>">Caisse › Catalogue</a> ; les masquer ici ne les efface pas.
    </p>
    <form method="post" action="<?= base_url('admin/caisse/parametres/photos') ?>">
      <?= csrf_field() ?>
      <div class="custom-control custom-switch mb-3">
        <input type="checkbox" class="custom-control-input" id="show_images" name="show_images" value="1" <?= $showImages ? 'checked' : '' ?>>
        <label class="custom-control-label font-weight-bold" for="show_images">Afficher les photos sur les touches de la caisse</label>
      </div>
      <button type="submit" class="btn btn-primary"><i class="fas fa-save mr-1"></i>Enregistrer</button>
    </form>
    <small class="text-muted d-block mt-2">La tablette applique le changement au prochain rechargement de la caisse (ou à la prochaine ouverture).</small>
  </div>
</div>

<?= $this->endSection() ?>
