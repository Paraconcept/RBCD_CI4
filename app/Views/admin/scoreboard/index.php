<?php use App\Models\ScoreboardMatchModel as M; ?>
<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>

<?php
$statusBadge = static fn (string $s): string => match ($s) {
    'live'      => '<span class="badge badge-danger"><i class="fas fa-circle mr-1"></i>En cours</span>',
    'scheduled' => '<span class="badge badge-info">Prévue</span>',
    'finished'  => '<span class="badge badge-success">Terminée</span>',
    default     => '<span class="badge badge-secondary">' . esc(M::STATUSES[$s] ?? $s) . '</span>',
};
$rows = static function (array $list) use ($statusBadge): void { ?>
    <table class="table table-sm table-bordered table-hover mb-0">
      <thead class="thead-rbcd">
        <tr>
          <th width="110">Date</th>
          <th width="80">Type</th>
          <th>Discipline</th>
          <th>Joueur 1</th>
          <th width="90" class="text-center">Score</th>
          <th>Joueur 2</th>
          <th width="90" class="text-center">Reprises</th>
          <th width="100">Billard</th>
          <th width="90" class="text-center">Statut</th>
          <th width="160" class="text-right">Actions</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($list as $m): ?>
        <?php $date = $m->finished_at ?? $m->scheduled_at; ?>
        <tr>
          <td><?= $date ? date('d/m/Y H:i', strtotime($date)) : '<span class="text-muted">—</span>' ?></td>
          <td><?= $m->type === 'official' ? '<span class="badge" style="background:#84252B;color:#fff">Officielle</span>' : '<span class="badge badge-secondary">Amicale</span>' ?></td>
          <td>
            <?= esc(M::disciplineLabel($m)) ?> · <?= esc(M::distanceLabel($m)) ?>
            <?php if ($competition = M::competitionLabel($m)): ?><br><small class="text-muted"><?= esc($competition) ?><?= !empty($m->match_number) ? ' · n° ' . esc($m->match_number) : '' ?></small><?php endif; ?>
          </td>
          <td class="<?= $m->winner == 1 ? 'font-weight-bold' : '' ?>">
            <?= esc(M::playerLabel($m, 'p1')) ?><br><small class="text-muted"><?= esc($m->p1_club) ?></small>
          </td>
          <td class="text-center align-middle"><?= $m->status === 'scheduled' ? '—' : implode(' – ', array_map(static fn ($p) => M::score($m, $p), M::playerKeys($m))) . (M::isSets($m) ? ' sets' : '') ?></td>
          <td>
            <?php foreach (array_slice(M::playerKeys($m), 1) as $i => $p): ?>
            <div class="<?= $m->winner == $i + 2 ? 'font-weight-bold' : '' ?>"><?= esc(M::playerLabel($m, $p)) ?><br><small class="text-muted"><?= esc($m->{$p . '_club'}) ?></small></div>
            <?php endforeach; ?>
          </td>
          <td class="text-center align-middle"><?= $m->status === 'scheduled' ? '—' : max(array_map(static fn ($p) => (int) $m->{$p . '_innings'}, M::playerKeys($m))) ?></td>
          <td><?= esc($m->table_name ?? '—') ?></td>
          <td class="text-center"><?= $statusBadge($m->status) ?></td>
          <td class="text-right text-nowrap">
            <?php if ($m->status !== 'scheduled'): ?>
              <a href="<?= base_url('admin/scoreboard/' . $m->id) ?>" class="btn btn-xs btn-info" data-toggle="tooltip" title="Feuille de match"><i class="fas fa-list-ol"></i></a>
              <?php if ($m->type === 'official'): ?>
              <a href="<?= base_url('admin/scoreboard/' . $m->id . '/pdf') ?>" target="_blank" class="btn btn-xs btn-primary" data-toggle="tooltip" title="Feuille de match PDF"><i class="fas fa-file-pdf"></i></a>
              <?php endif; ?>
            <?php endif; ?>
            <?php if (!M::isTrio($m)): ?>
            <a href="<?= base_url('admin/scoreboard/' . $m->id . '/edit') ?>" class="btn btn-xs btn-warning" data-toggle="tooltip" title="Modifier"><i class="fas fa-pen"></i></a>
            <?php endif; ?>
            <?php if ($m->status !== 'scheduled' && $m->type === 'official'): ?>
              <form method="post" action="<?= base_url('admin/scoreboard/' . $m->id . '/reset') ?>" class="d-inline"
                    onsubmit="return confirm('Remettre cette rencontre à zéro ? Toutes les reprises seront effacées.')">
                <?= csrf_field() ?>
                <button class="btn btn-xs btn-secondary" data-toggle="tooltip" title="Remettre à zéro"><i class="fas fa-undo"></i></button>
              </form>
            <?php endif; ?>
            <form method="post" action="<?= base_url('admin/scoreboard/' . $m->id . '/delete') ?>" class="d-inline"
                  onsubmit="return confirm('Supprimer définitivement cette rencontre ?')">
              <?= csrf_field() ?>
              <button class="btn btn-xs btn-danger" data-toggle="tooltip" title="Supprimer"><i class="fas fa-trash"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
<?php }; ?>

<?php
$tabs = [
    'upcoming' => ['Rencontres prévues et en cours', 'fa-calendar-check', base_url('admin/scoreboard'), $pager->getTotal('upcoming')],
    'finished' => ['Rencontres officielles terminées', 'fa-flag-checkered', base_url('admin/scoreboard?tab=termines'), $pager->getTotal('finished')],
];
?>
<div class="d-flex justify-content-end mb-3">
  <a href="<?= base_url('marquoir') ?>" target="_blank" class="btn btn-default btn-sm mr-2"><i class="fas fa-tv mr-1"></i>Ouvrir le marquoir</a>
  <a href="<?= base_url('admin/scoreboard/create') ?>" class="btn btn-primary btn-sm"><i class="fas fa-plus mr-1"></i>Nouvelle rencontre</a>
</div>

<div class="card card-primary card-outline card-outline-tabs">
  <div class="card-header p-0 border-bottom-0">
    <ul class="nav nav-tabs">
      <?php foreach ($tabs as $key => [$label, $icon, $url, $count]): ?>
      <li class="nav-item">
        <a class="nav-link<?= $tab === $key ? ' active' : '' ?>" href="<?= $url ?>">
          <i class="fas <?= $icon ?> mr-2"></i><?= $label ?> <span class="badge badge-<?= $tab === $key ? 'primary' : 'secondary' ?> ml-1"><?= $count ?></span>
        </a>
      </li>
      <?php endforeach; ?>
    </ul>
  </div>

  <?php if ($tab === 'upcoming'): ?>
  <div class="card-body">
    <?php if (!$upcoming): ?>
      <p class="text-muted text-center mb-0">Aucune rencontre prévue.</p>
    <?php else: $rows($upcoming); endif; ?>
    <?php if ($pager->getPageCount('upcoming') > 1): ?>
      <div class="d-flex justify-content-end mt-3"><?= $pager->links('upcoming', 'admin_pager') ?></div>
    <?php endif; ?>
  </div>
  <?php else: ?>
  <div class="card-body">
    <?php if (!$finished): ?>
      <p class="text-muted text-center mb-0">Aucune partie officielle terminée.</p>
    <?php else: $rows($finished); endif; ?>
    <?php if ($pager->getPageCount('finished') > 1): ?>
      <div class="d-flex justify-content-end mt-3"><?= $pager->links('finished', 'admin_pager') ?></div>
    <?php endif; ?>
  </div>
  <?php
  $nb      = count($purgeable['matches']);
  // Le compteur du bouton ne reprend que les officielles : les amicales disparaissent d'elles-mêmes
  $details = [$purgeable['official'] . ' partie(s) officielle(s)'];
  if ($purgeable['friendly'])   $details[] = $purgeable['friendly'] . ' partie(s) amicale(s) récente(s)';
  if ($purgeable['encounters']) $details[] = count($purgeable['encounters']) . ' rencontre(s) d\'équipe';
  if ($purgeable['finals'])     $details[] = count($purgeable['finals']) . ' finale(s)';
  if ($purgeable['pools'])      $details[] = count($purgeable['pools']) . ' poule(s) 5 quilles';
  ?>
  <div class="card-footer d-flex align-items-center">
    <small class="text-muted mr-3">
      <i class="fas fa-info-circle mr-1"></i>Les parties amicales ne sont pas listées ici : visibles le jour même dans « Dernières parties » sur la page du billard, elles sont effacées automatiquement le lendemain.
      En fin de saison, « Nettoyer les rencontres » efface toutes les parties terminées ou annulées, avec leurs feuilles de match,
      ainsi que les rencontres d'équipe et finales entièrement terminées. Les rencontres prévues ou en cours sont conservées.
    </small>
    <form method="post" action="<?= base_url('admin/scoreboard/purge') ?>" class="ml-auto"
          onsubmit="return confirm(<?= esc(json_encode("Nettoyer les rencontres ?\n\nSeront effacées définitivement :\n• " . implode("\n• ", $details) . "\n\nPensez à imprimer ou enregistrer les feuilles utiles avant. Cette action est irréversible."), 'attr') ?>)">
      <?= csrf_field() ?>
      <button class="btn btn-danger btn-sm text-nowrap" <?= $nb ? '' : 'disabled' ?>><i class="fas fa-broom mr-1"></i>Nettoyer les rencontres<?= $purgeable['official'] ? ' (' . $purgeable['official'] . ')' : '' ?></button>
    </form>
  </div>
  <?php endif; ?>
</div>

<?= $this->endSection() ?>

<?= $this->section('scripts') ?>
<script>
$(function () { $('[data-toggle="tooltip"]').tooltip({ trigger: 'hover' }); });
</script>
<?= $this->endSection() ?>
