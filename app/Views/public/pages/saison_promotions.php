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
            Changements de catégorie des joueurs du RBC Disonais pour la saison <strong><?= esc($season) ?></strong>.
          </p>
        </div>
      </div>
    </div>

    <?= view('public/pages/_promotions_legend') ?>

    <div class="row">
      <div class="col-md-10 mx-auto">
        <div class="accordion tm-accordion accordion-classic accordion-theme-colored1" id="promotionsAccordion">
          <div class="accordion-item">
            <h2 class="accordion-header" id="heading-season">
              <button class="accordion-button" type="button"
                      data-bs-toggle="collapse" data-bs-target="#season-panel"
                      aria-expanded="true" aria-controls="season-panel">
                <i class="fas fa-sort-amount-up-alt me-3" style="opacity:.7"></i>
                <strong>Saison <?= esc($season) ?></strong>
                <span class="sr-count ms-3"><?= count($rows) ?> changement<?= count($rows) > 1 ? 's' : '' ?></span>
              </button>
            </h2>
            <div id="season-panel" class="accordion-collapse collapse show"
                 aria-labelledby="heading-season" data-bs-parent="#promotionsAccordion">
              <div class="accordion-body py-0 px-0">
                <?php if (empty($rows)): ?>
                <div class="text-center text-muted py-40">
                  <i class="fas fa-sort-amount-up-alt fa-3x mb-20" style="color:#ccc"></i>
                  <p>Aucune promotion ni rétrogradation enregistrée pour la saison <?= esc($season) ?>.</p>
                </div>
                <?php else: ?>
                <?= view('public/pages/_promotions_list', ['rows' => $rows, 'categoryScale' => $categoryScale]) ?>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="row mt-20">
      <div class="col-12 text-center">
        <a href="<?= base_url('archives/promotions') ?>" class="btn-sr-archives">
          <i class="fas fa-archive me-2"></i>Voir toutes les saisons précédentes
        </a>
      </div>
    </div>

  </div>
</section>

<?= $this->endSection() ?>

<?= $this->section('styles') ?>
<?= view('public/pages/_promotions_styles') ?>
<?= $this->endSection() ?>
