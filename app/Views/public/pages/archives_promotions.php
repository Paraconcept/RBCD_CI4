<?= $this->extend('public/layouts/main') ?>

<?= $this->section('content') ?>

<section class="section-padding">
  <div class="container">

    <div class="row">
      <div class="col-md-10 col-lg-8 mx-auto mb-40">
        <div class="tm-sc-heading">
          <h3 class="heading-title text-center">Promotions / Rétrogradations</h3>
          <div class="heading-border-line"></div>
          <p class="heading-description text-center text-dark mt-20">
            Changements de catégorie des joueurs du RBC Disonais, saison après saison.
          </p>
        </div>
      </div>
    </div>

    <?= view('public/pages/_promotions_legend') ?>

    <?php if (empty($bySeason)): ?>
    <div class="row">
      <div class="col-md-8 offset-md-2 text-center text-muted py-40">
        <i class="fas fa-sort-amount-up-alt fa-3x mb-20" style="color:#ccc"></i>
        <p>Aucune promotion ni rétrogradation enregistrée pour le moment.</p>
      </div>
    </div>
    <?php else: ?>
    <div class="row">
      <div class="col-md-10 mx-auto">
        <div class="accordion tm-accordion accordion-classic accordion-theme-colored1" id="promotionsAccordion">
          <?php foreach ($bySeason as $season => $rows): ?>
          <?php $sid = 'season-' . str_replace('-', '', $season); ?>
          <div class="accordion-item">
            <h2 class="accordion-header" id="heading-<?= $sid ?>">
              <button class="accordion-button collapsed" type="button"
                      data-bs-toggle="collapse" data-bs-target="#<?= $sid ?>"
                      aria-expanded="false" aria-controls="<?= $sid ?>">
                <i class="fas fa-sort-amount-up-alt me-3" style="opacity:.7"></i>
                <strong>Saison <?= esc($season) ?></strong>
                <span class="sr-count ms-3"><?= count($rows) ?> changement<?= count($rows) > 1 ? 's' : '' ?></span>
              </button>
            </h2>
            <div id="<?= $sid ?>" class="accordion-collapse collapse"
                 aria-labelledby="heading-<?= $sid ?>" data-bs-parent="#promotionsAccordion">
              <div class="accordion-body py-0 px-0">
                <?= view('public/pages/_promotions_list', ['rows' => $rows, 'categoryScale' => $categoryScale]) ?>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>

  </div>
</section>

<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<?= view('public/pages/_promotions_styles') ?>
<?= $this->endSection() ?>
