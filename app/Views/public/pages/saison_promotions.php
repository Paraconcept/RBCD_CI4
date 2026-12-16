<?= $this->extend('public/layouts/main') ?>

<?= $this->section('styles') ?>
<style>
.promo-season-bar { display:flex; align-items:center; justify-content:center; gap:12px; flex-wrap:wrap; margin-bottom:36px; }
.promo-season-bar label { font-weight:700; color:#333; margin:0; }
.promo-season-select {
    padding:6px 14px; border:2px solid #84252B; border-radius:5px;
    font-weight:600; background:#fff; cursor:pointer; color:#333;
}
.promo-section-title {
    display:flex; align-items:center; gap:10px;
    font-size:1.05rem; font-weight:700; text-transform:uppercase; letter-spacing:.5px;
    padding:10px 16px; border-radius:6px; margin-bottom:18px;
}
.promo-section-title .promo-count { margin-left:auto; font-size:.85rem; font-weight:600; opacity:.8; text-transform:none; letter-spacing:0; }
.promo-section-title.promotion        { background:#e8f5e9; color:#2e7d32; border-left:5px solid #4caf50; }
.promo-section-title.reclassification { background:#e3f2fd; color:#1565c0; border-left:5px solid #42a5f5; }
.promo-section-title.relegation       { background:#fce4ec; color:#c62828; border-left:5px solid #e53935; }

.promo-grid { display:grid; grid-template-columns:repeat(3, 1fr); gap:14px; margin-bottom:40px; }
@media (max-width:991px) { .promo-grid { grid-template-columns:repeat(2, 1fr); } }
@media (max-width:575px) { .promo-grid { grid-template-columns:1fr; } }

.promo-card {
    background:#fff; border:1px solid #e5e5e5; border-radius:8px; padding:14px;
    display:flex; align-items:center; gap:12px; color:inherit; text-decoration:none;
    transition:box-shadow .15s, border-color .15s;
}
a.promo-card:hover { box-shadow:0 3px 12px rgba(0,0,0,.1); border-color:#84252B; color:inherit; }
.promo-photo {
    width:52px; height:52px; border-radius:50%; flex-shrink:0; overflow:hidden;
    border:2px solid #84252B; background:#f0f0f0;
    display:flex; align-items:center; justify-content:center; color:#bbb; font-size:1.3rem;
}
.promo-photo img { width:100%; height:100%; object-fit:cover; display:block; }
.promo-info { flex:1; min-width:0; }
.promo-name { font-weight:700; font-size:.92rem; color:#222; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.promo-name span { font-weight:400; }
.promo-discipline {
    display:inline-block; font-size:.72rem; font-weight:600; color:#fff; background:#555;
    border-radius:3px; padding:1px 7px; margin-top:3px;
}
.promo-move { display:flex; align-items:center; flex-wrap:wrap; gap:6px; font-size:.85rem; font-weight:700; color:#333; margin-top:5px; }
.promo-move small { font-weight:400; color:#888; }
.promo-arrow { color:#84252B; }
.promo-badge {
    width:30px; height:30px; border-radius:50%; flex-shrink:0;
    display:flex; align-items:center; justify-content:center; font-size:.9rem;
}
.promo-badge.promotion        { background:#e8f5e9; color:#2e7d32; }
.promo-badge.reclassification { background:#e3f2fd; color:#1565c0; }
.promo-badge.relegation       { background:#fce4ec; color:#c62828; }
.promo-empty { color:#999; text-align:center; padding:40px 0; }
</style>
<?= $this->endSection() ?>

<?= $this->section('content') ?>

<?php
use App\Models\MemberPromotionModel;

$isLoggedIn = (bool) session()->get('member_logged_in');
$sections = [
    'promotion'        => ['title' => 'Promotions',      'icon' => 'fa-arrow-up'],
    'reclassification' => ['title' => 'Reclassements',   'icon' => 'fa-exchange-alt'],
    'relegation'       => ['title' => 'Rétrogradations', 'icon' => 'fa-arrow-down'],
];
$catLabel = function (string $mode, string $code) use ($categoryScale): string {
    $scale = $categoryScale["{$mode}|{$code}"] ?? null;
    return esc($code) . ($scale ? ' <small>(' . (int) $scale->points . ' pts)</small>' : '');
};
$total = array_sum(array_map('count', $grouped));
?>

<section class="section-padding">
  <div class="container">

    <div class="row">
      <div class="col-md-10 col-lg-8 mx-auto mb-30">
        <div class="tm-sc-heading">
          <h3 class="heading-title text-center">Promotions / Rétrogradations</h3>
          <div class="heading-border-line"></div>
          <p class="heading-description text-center text-dark mt-20">
            Changements de catégorie des joueurs du RBC Disonais, saison par saison.
          </p>
        </div>
      </div>
    </div>

    <div class="promo-season-bar">
      <label for="promoSeason"><i class="fas fa-calendar-alt me-2" style="color:#84252B"></i>Saison :</label>
      <select id="promoSeason" class="promo-season-select"
              onchange="window.location.href='<?= base_url('saison/promotions/') ?>' + this.value">
        <?php foreach ($seasons as $s): ?>
          <option value="<?= esc($s) ?>" <?= $s === $season ? 'selected' : '' ?>><?= esc($s) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <?php if ($total === 0): ?>
      <div class="promo-empty">
        <i class="fas fa-sort-amount-up-alt fa-3x mb-20 d-block" style="color:#ccc"></i>
        Aucune promotion ni rétrogradation pour la saison <?= esc($season) ?>.
      </div>
    <?php else: ?>

      <?php foreach ($sections as $type => $sec): ?>
      <?php if (empty($grouped[$type])) continue; ?>
      <div class="promo-section-title <?= $type ?>">
        <i class="fas <?= $sec['icon'] ?>"></i><?= $sec['title'] ?>
        <span class="promo-count"><?= count($grouped[$type]) ?> joueur<?= count($grouped[$type]) > 1 ? 's' : '' ?></span>
      </div>
      <div class="promo-grid">
        <?php foreach ($grouped[$type] as $r): ?>
        <?php
          $showPhoto = $r->photo && ($r->show_photo || ($isLoggedIn && $r->show_photo_members));
          $tag       = $r->is_active ? 'a' : 'div';
          $href      = $r->is_active ? ' href="' . base_url('club/membres/' . $r->member_id) . '"' : '';
        ?>
        <<?= $tag ?> class="promo-card"<?= $href ?>>
          <div class="promo-photo">
            <?php if ($showPhoto): ?>
              <img src="<?= base_url('uploads/members/' . esc($r->photo)) ?>" alt="<?= esc($r->last_name . ' ' . $r->first_name) ?>">
            <?php else: ?>
              <i class="fas fa-user"></i>
            <?php endif; ?>
          </div>
          <div class="promo-info">
            <div class="promo-name"><?= esc(mb_strtoupper($r->last_name ?? '?')) ?> <span><?= esc($r->first_name ?? '') ?></span></div>
            <span class="promo-discipline"><?= esc(MemberPromotionModel::gameModeLabel($r->game_mode)) ?></span>
            <div class="promo-move">
              <span><?= $catLabel($r->game_mode, $r->old_category) ?></span>
              <i class="fas fa-long-arrow-alt-right promo-arrow"></i>
              <span><?= $catLabel($r->game_mode, $r->new_category) ?></span>
            </div>
          </div>
          <div class="promo-badge <?= $type ?>"><i class="fas <?= $sec['icon'] ?>"></i></div>
        </<?= $tag ?>>
        <?php endforeach; ?>
      </div>
      <?php endforeach; ?>

    <?php endif; ?>

  </div>
</section>

<?= $this->endSection() ?>
