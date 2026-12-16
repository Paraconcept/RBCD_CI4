<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>

<?php
use App\Models\MemberPromotionModel;

$typeBadge = static fn (string $type): string => match ($type) {
    'promotion'        => '<span class="badge badge-success"><i class="fas fa-arrow-up mr-1"></i>Promotion</span>',
    'relegation'       => '<span class="badge badge-danger"><i class="fas fa-arrow-down mr-1"></i>Rétrogradation</span>',
    'reclassification' => '<span class="badge badge-info"><i class="fas fa-exchange-alt mr-1"></i>Reclassement</span>',
    default            => '<span class="badge badge-secondary">' . esc($type) . '</span>',
};
$openSeason = isset($grouped[SAISON_EN_COURS]) ? SAISON_EN_COURS : array_key_first($grouped);
$accordionId = 'accordionPromotions';
?>

<div class="card card-outline card-primary">
  <div class="card-header d-flex align-items-center">
    <h3 class="card-title mb-0"><i class="fas fa-sort-amount-up-alt mr-2"></i>Promotions / Rétrogradations</h3>
    <div class="ml-auto">
      <a href="<?= base_url('admin/promotions/create') ?>" class="btn btn-primary btn-sm">
        <i class="fas fa-plus mr-1"></i>Nouvelle entrée
      </a>
    </div>
  </div>
  <div class="card-body p-0 mt-4">

    <?php if (empty($grouped)): ?>
    <div class="text-center text-muted py-4">
      <i class="fas fa-sort-amount-up-alt fa-2x mb-2 d-block" style="color:#ccc"></i>
      Aucune promotion ni rétrogradation enregistrée.
    </div>

    <?php else: ?>
    <div id="<?= $accordionId ?>">
    <?php foreach ($grouped as $season => $rows): ?>
    <?php
      $isOpen = ($season === $openSeason);
      $slug   = 'season-' . preg_replace('/[^a-z0-9]+/i', '-', (string) $season);
      $counts = array_count_values(array_map(static fn ($r) => $r->type, $rows));
    ?>
    <div class="card card-secondary mb-0 rounded-0 border-left-0 border-right-0">

      <div class="card-header p-0" id="heading-<?= $slug ?>">
        <button class="btn btn-link w-100 text-left px-3 py-2 d-flex justify-content-between align-items-center<?= $isOpen ? '' : ' collapsed' ?>"
                type="button" data-toggle="collapse" data-target="#<?= $slug ?>"
                aria-expanded="<?= $isOpen ? 'true' : 'false' ?>" aria-controls="<?= $slug ?>">
          <span>
            <i class="fas fa-calendar-alt mr-2 text-muted"></i>
            <strong>Saison <?= esc($season) ?></strong>
          </span>
          <span class="d-flex align-items-center">
            <?php if (!empty($counts['promotion'])): ?>
              <span class="badge badge-success mr-1" title="Promotions"><i class="fas fa-arrow-up mr-1"></i><?= $counts['promotion'] ?></span>
            <?php endif; ?>
            <?php if (!empty($counts['reclassification'])): ?>
              <span class="badge badge-info mr-1" title="Reclassements"><i class="fas fa-exchange-alt mr-1"></i><?= $counts['reclassification'] ?></span>
            <?php endif; ?>
            <?php if (!empty($counts['relegation'])): ?>
              <span class="badge badge-danger mr-1" title="Rétrogradations"><i class="fas fa-arrow-down mr-1"></i><?= $counts['relegation'] ?></span>
            <?php endif; ?>
            <i class="fas fa-chevron-down accordion-chevron ml-2"></i>
          </span>
        </button>
      </div>

      <div id="<?= $slug ?>" style="padding:10px;"
           class="collapse<?= $isOpen ? ' show' : '' ?>"
           aria-labelledby="heading-<?= $slug ?>" data-parent="#<?= $accordionId ?>">
        <table class="table table-sm table-bordered table-hover mb-1">
          <thead class="thead-rbcd">
            <tr>
              <th>Joueur</th>
              <th width="170">Discipline</th>
              <th width="130" class="text-center">Ancienne</th>
              <th width="30"></th>
              <th width="130" class="text-center">Nouvelle</th>
              <th width="140" class="text-center">Type</th>
              <th width="80" class="text-right">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
            <tr>
              <td>
                <strong><?= esc(mb_strtoupper($r->last_name ?? '?')) ?></strong> <?= esc($r->first_name ?? '') ?>
                <?php if ($r->frbb_license): ?><small class="text-muted">(<?= esc($r->frbb_license) ?>)</small><?php endif; ?>
              </td>
              <td><?= esc(MemberPromotionModel::gameModeLabel($r->game_mode)) ?></td>
              <td class="text-center font-weight-bold"><?= esc($r->old_category) ?></td>
              <td class="text-center text-muted"><i class="fas fa-long-arrow-alt-right"></i></td>
              <td class="text-center font-weight-bold"><?= esc($r->new_category) ?></td>
              <td class="text-center"><?= $typeBadge($r->type) ?></td>
              <td class="text-right" style="white-space:nowrap">
                <a href="<?= base_url('admin/promotions/' . $r->id . '/edit') ?>" class="btn btn-xs btn-warning" title="Modifier">
                  <i class="fas fa-edit"></i>
                </a>
                <form method="post" action="<?= base_url('admin/promotions/' . $r->id . '/delete') ?>"
                      class="d-inline" onsubmit="return confirm('Supprimer cette entrée ?')">
                  <?= csrf_field() ?>
                  <button type="submit" class="btn btn-xs btn-danger" title="Supprimer"><i class="fas fa-trash"></i></button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

    </div>
    <?php endforeach; ?>
    </div>
    <?php endif; ?>

  </div>
</div>

<style>
.accordion-chevron { transition: transform .25s ease; font-size: .75rem; }
.btn-link[aria-expanded="true"] .accordion-chevron { transform: rotate(180deg); }
.btn-link:hover, .btn-link:focus { text-decoration: none; color: inherit; }
.card-secondary .card-header .btn-link,
.card-secondary .card-header .btn-link:hover,
.card-secondary .card-header .btn-link:focus { color: #fff; }
.card-secondary .card-header .badge { font-size: .9rem; font-weight: 600; }
</style>

<?= $this->endSection() ?>
