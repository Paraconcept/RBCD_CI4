<?php
/**
 * Partial : liste des promotions / rétrogradations / reclassements d'une saison (même présentation que les résultats sportifs).
 * Variables attendues : $rows (array, triées par joueur), $categoryScale (array)
 */
use App\Models\MemberPromotionModel;

$isLoggedIn = (bool) session()->get('member_logged_in');
$rowsArr    = array_values($rows);
$rowCount   = count($rowsArr);
$catLabel   = static function (string $mode, string $code) use ($categoryScale): string {
    $scale = $categoryScale["{$mode}|{$code}"] ?? null;
    return '<strong>' . esc($code) . '</strong>' . ($scale ? ' <small>(' . (int) $scale->points . ' pts)</small>' : '');
};
?>
<ul class="sr-list">
  <?php foreach ($rowsArr as $i => $r): ?>
  <?php
    $isGroupEnd = ($i === $rowCount - 1) || ($rowsArr[$i + 1]->member_id !== $r->member_id);
    $name       = mb_strtoupper($r->last_name ?? '?') . ' ' . ($r->first_name ?? '');
    $showPhoto  = $r->photo && ($r->show_photo || ($isLoggedIn && $r->show_photo_members));
    $memberUrl  = $r->is_active ? base_url('club/membres/' . $r->member_id) : null;
    $icon       = MemberPromotionModel::ICONS[$r->type] ?? 'fa-circle';
    $typeLabel  = MemberPromotionModel::TYPES[$r->type] ?? $r->type;
  ?>
  <li class="sr-item<?= $isGroupEnd ? ' sr-item-group-end' : '' ?>">

    <?php if ($memberUrl): ?>
    <a href="<?= esc($memberUrl) ?>" class="sr-photo" title="Fiche de <?= esc($name) ?>">
    <?php else: ?>
    <div class="sr-photo">
    <?php endif; ?>
      <?php if ($showPhoto): ?>
        <img src="<?= base_url('uploads/members/' . esc($r->photo)) ?>" alt="<?= esc($name) ?>">
      <?php else: ?>
        <i class="fas fa-user"></i>
      <?php endif; ?>
    <?php if ($memberUrl): ?>
    </a>
    <?php else: ?>
    </div>
    <?php endif; ?>

    <div class="sr-type-col">
      <span class="promo-square promo-square-<?= esc($r->type) ?>" title="<?= esc($typeLabel) ?>"><i class="fas <?= $icon ?>"></i></span>
    </div>

    <div class="sr-info">
      <div class="sr-title"><?= esc($name) ?></div>
      <div class="sr-winner"><strong><?= esc($typeLabel) ?> :</strong> <?= esc(MemberPromotionModel::gameModeLabel($r->game_mode, true)) ?></div>
    </div>

    <div class="sr-date-col promo-cat-col">
      <span class="sr-date-label"><i class="fas fa-layer-group me-1"></i>Catégorie :</span>
      <span class="sr-date-value">
        <?= $catLabel($r->game_mode, $r->old_category) ?>
        <i class="fas fa-long-arrow-alt-right promo-arrow"></i>
        <?= $catLabel($r->game_mode, $r->new_category) ?>
      </span>
    </div>

  </li>
  <?php endforeach; ?>
</ul>
