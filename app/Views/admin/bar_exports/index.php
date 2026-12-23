<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>

<div class="row">
  <?php foreach ([
      ['id' => 'week',  'title' => 'Export hebdomadaire', 'icon' => 'fa-calendar-week', 'name' => 'week',  'items' => $weeks,  'default' => $defaultWeek,
       'hint' => 'Du dimanche au samedi. Par défaut : la semaine écoulée.'],
      ['id' => 'month', 'title' => 'Export mensuel',      'icon' => 'fa-calendar-alt',  'name' => 'month', 'items' => $months, 'default' => $defaultMonth,
       'hint' => 'Du 1er au dernier jour du mois. Par défaut : le mois précédent.'],
  ] as $c): ?>
    <div class="col-md-6">
      <div class="card card-outline card-primary">
        <div class="card-header">
          <h3 class="card-title"><i class="fas <?= $c['icon'] ?> mr-2"></i><?= $c['title'] ?></h3>
        </div>
        <div class="card-body">
          <p class="text-muted"><?= $c['hint'] ?></p>
          <select id="<?= $c['id'] ?>Select" class="form-control mb-3">
            <?php foreach ($c['items'] as $i): ?>
              <option value="<?= esc($i['value']) ?>" <?= $i['value'] === $c['default'] ? 'selected' : '' ?>><?= esc(ucfirst($i['label'])) ?></option>
            <?php endforeach; ?>
          </select>
          <a href="#" data-target="<?= $c['id'] ?>" data-format="pdf" class="btn btn-danger export-btn mr-2"><i class="fas fa-file-pdf mr-1"></i>Exporter PDF</a>
          <a href="#" data-target="<?= $c['id'] ?>" data-format="xls" class="btn btn-success export-btn"><i class="fas fa-file-excel mr-1"></i>Exporter XLS</a>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<p class="text-muted">
  Chaque export contient un tableau par service (espèces, Bancontact, pourboires, ventes et TVA 21 %) avec le total de la période,
  ainsi que les ventes par produit. Les services non clôturés sont signalés : leurs chiffres sont provisoires.
</p>

<script>
document.querySelectorAll('.export-btn').forEach(function (b) {
  b.addEventListener('click', function (e) {
    e.preventDefault();
    var id = b.dataset.target, fmt = b.dataset.format;
    var url = '<?= base_url('admin/caisse/exports') ?>/' + id + '/' + fmt + '?' + id + '=' + encodeURIComponent(document.getElementById(id + 'Select').value);
    if (fmt === 'pdf') { window.open(url, '_blank'); } else { window.location.href = url; }
  });
});
</script>

<?= $this->endSection() ?>
