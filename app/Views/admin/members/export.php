<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>

<?php
$selFields = old('fields', $prefs['fields']);
$selStatus = old('status', $prefs['status']);
$selFlags  = old('flags', $prefs['flags']);
$selOrient = old('orient', $prefs['orient']);
?>

<div class="alert alert-warning">
    <i class="fas fa-user-shield mr-2"></i>
    <strong>Rappel RGPD :</strong> ces données personnelles sont réservées à l'usage interne du club.
    N'exportez que les champs nécessaires, ne transmettez pas le fichier à des tiers et supprimez-le dès qu'il n'est plus utile.
    Le n° national, l'adresse et la date de naissance sont particulièrement sensibles.
</div>

<form method="post" action="<?= base_url('admin/members/export') ?>" id="exportForm">
    <?= csrf_field() ?>

    <div class="card card-outline card-primary">
        <div class="card-header d-flex align-items-center">
            <h3 class="card-title"><i class="fas fa-file-export mr-2"></i>Exporter les membres</h3>
            <a href="<?= base_url('admin/members') ?>" class="btn btn-secondary btn-sm ml-auto">
                <i class="fas fa-arrow-left mr-1"></i> Retour
            </a>
        </div>
        <div class="card-body">

            <h5 class="mb-3">1. Membres à exporter</h5>
            <div class="row mb-4">
                <div class="col-md-4">
                    <label class="d-block">Statut</label>
                    <?php foreach ($statuses as $key => $label): ?>
                        <div class="custom-control custom-radio custom-control-inline">
                            <input type="radio" class="custom-control-input" id="status_<?= $key ?>" name="status"
                                   value="<?= $key ?>" <?= $selStatus === $key ? 'checked' : '' ?>>
                            <label class="custom-control-label" for="status_<?= $key ?>"><?= esc($label) ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="col-md-8">
                    <label class="d-block">Limiter à <small class="text-muted">(facultatif — un membre est repris s'il correspond à au moins une case)</small></label>
                    <?php foreach ($flagList as $key => $label): ?>
                        <div class="custom-control custom-checkbox custom-control-inline">
                            <input type="checkbox" class="custom-control-input" id="flag_<?= $key ?>" name="flags[]"
                                   value="<?= $key ?>" <?= in_array($key, $selFlags, true) ? 'checked' : '' ?>>
                            <label class="custom-control-label" for="flag_<?= $key ?>"><?= esc($label) ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <h5 class="mb-3">2. Champs à exporter</h5>
            <div class="row">
                <?php foreach ($groups as $groupLabel => $fields): ?>
                    <div class="col-lg-3 col-md-6 mb-3">
                        <div class="card card-secondary card-outline h-100 mb-0">
                            <div class="card-header py-2 d-flex align-items-center">
                                <h3 class="card-title mb-0"><?= esc($groupLabel) ?></h3>
                                <div class="ml-auto">
                                    <a href="#" class="btn btn-xs btn-outline-secondary group-toggle" data-check="1">Tout</a>
                                    <a href="#" class="btn btn-xs btn-outline-secondary group-toggle" data-check="0">Aucun</a>
                                </div>
                            </div>
                            <div class="card-body py-2">
                                <?php if ($groupLabel === 'Cotisations'): ?>
                                    <p class="small text-muted mb-2">Année <?= $year ?> — saison FRBB <?= $season ?>-<?= $season + 1 ?></p>
                                <?php endif; ?>
                                <?php foreach ($fields as $key => $label): ?>
                                    <div class="custom-control custom-checkbox">
                                        <input type="checkbox" class="custom-control-input field-check" id="field_<?= $key ?>"
                                               name="fields[]" value="<?= $key ?>" <?= in_array($key, $selFields, true) ? 'checked' : '' ?>>
                                        <label class="custom-control-label font-weight-normal" for="field_<?= $key ?>">
                                            <?= esc($label) ?>
                                            <?php if ($key === 'reg_nat'): ?><i class="fas fa-exclamation-triangle text-warning ml-1" title="Donnée sensible"></i><?php endif; ?>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <p class="small text-muted mt-2 mb-4">
                <span id="fieldCount">0</span> champ(s) sélectionné(s). Les colonnes suivent toujours l'ordre ci-dessus.
            </p>

            <h5 class="mb-3">3. Format</h5>
            <div class="row align-items-end">
                <div class="col-md-4 mb-3">
                    <label for="orient">Orientation du PDF</label>
                    <select name="orient" id="orient" class="form-control form-control-sm">
                        <option value="auto" <?= $selOrient === 'auto' ? 'selected' : '' ?>>Automatique (paysage au-delà de 6 colonnes)</option>
                        <option value="portrait" <?= $selOrient === 'portrait' ? 'selected' : '' ?>>Portrait</option>
                        <option value="landscape" <?= $selOrient === 'landscape' ? 'selected' : '' ?>>Paysage</option>
                    </select>
                </div>
                <div class="col-md-8 mb-3 text-md-right">
                    <button type="submit" name="format" value="xlsx" class="btn btn-success mr-2">
                        <i class="fas fa-file-excel mr-1"></i> Exporter en XLS
                    </button>
                    <button type="submit" name="format" value="pdf" class="btn btn-danger" formtarget="_blank">
                        <i class="fas fa-file-pdf mr-1"></i> Exporter en PDF
                    </button>
                </div>
            </div>

        </div>
    </div>
</form>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$(function() {
    function refreshCount() {
        $('#fieldCount').text($('.field-check:checked').length);
    }

    $('.group-toggle').on('click', function(e) {
        e.preventDefault();
        $(this).closest('.card').find('.field-check').prop('checked', $(this).data('check') == 1);
        refreshCount();
    });

    $('.field-check').on('change', refreshCount);

    $('#exportForm').on('submit', function(e) {
        if ($('.field-check:checked').length === 0) {
            e.preventDefault();
            Swal.fire({ icon: 'warning', title: 'Aucun champ', text: 'Sélectionnez au moins un champ à exporter.' });
        }
    });

    refreshCount();
});
</script>
<?= $this->endSection() ?>
