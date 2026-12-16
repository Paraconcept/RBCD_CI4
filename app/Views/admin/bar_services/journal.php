<?= $this->extend('admin/layouts/main') ?>
<?= $this->section('content') ?>
<?php
use App\Models\BarServiceModel;
use App\Models\BarTicketEventModel;
use App\Models\BarTicketModel;

$eur  = static fn ($n): string => number_format((float) $n, 2, ',', ' ') . ' €';
$sign = static fn ($n): string => ((float) $n > 0 ? '+' : ((float) $n < 0 ? '−' : '')) . number_format(abs((float) $n), 2, ',', ' ') . ' €';
$base = base_url('admin/caisse/services/' . $service->id . '/journal');
$a    = $alerts;
$late = BarTicketEventModel::LATE_AFTER_MINUTES;
?>

<div class="card card-outline card-primary">
  <div class="card-header d-flex align-items-center">
    <h3 class="card-title"><i class="fas fa-clipboard-list mr-2"></i>Journal · <?= esc($service->envelope_code) ?> · <?= date('d/m/Y', strtotime($service->service_date)) ?> · <?= BarServiceModel::PERIODS[$service->period] ?></h3>
    <div class="ml-auto">
      <a href="<?= base_url('admin/caisse/services/' . $service->id) ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left mr-1"></i>Tickets du service</a>
    </div>
  </div>
  <div class="card-body">
    <div class="row mb-3">
      <div class="col-md-3"><?php if (count($service->shifts) > 1): ?><div class="small text-muted">Barmen du service</div><?php foreach ($service->shifts as $sh): ?><div class="mb-0"><b><?= esc((string) $sh->member_name) ?></b> <span class="small text-muted"><?= substr((string) $sh->started_at, 11, 5) ?> → <?= $sh->ended_at ? substr((string) $sh->ended_at, 11, 5) : '…' ?></span></div><?php endforeach; ?><?php else: ?><div class="small text-muted">Barman du service</div><div class="h5 mb-0"><?= esc(mb_strtoupper((string) $service->bartender_name, 'UTF-8')) ?></div><?php endif; ?></div>
      <div class="col-md-3"><div class="small text-muted">Retraits tardifs (<?= $late ?> min et plus)</div><div class="h5 mb-0 <?= $a['late'] ? 'text-warning' : '' ?>"><?= $a['late'] ?> <small>(<?= $sign(-$a['late_amount']) ?>)</small></div></div>
      <div class="col-md-3"><div class="small text-muted">Tous les retraits</div><div class="h5 mb-0"><?= $a['removed'] ?> <small>(<?= $sign(-$a['removed_amount']) ?>)</small></div></div>
      <div class="col-md-3"><div class="small text-muted">Tickets annulés</div><div class="h5 mb-0 <?= $a['cancelled'] ? 'text-danger' : '' ?>"><?= $a['cancelled'] ?> <small>(<?= $sign(-$a['cancelled_amount']) ?>)</small></div></div>
    </div>

    <div class="d-flex align-items-center mb-2">
      <div class="btn-group btn-group-sm mr-3">
        <a href="<?= $base . ($ticket ? '?ticket=' . $ticket->id : '') ?>" class="btn <?= $onlyAlerts ? 'btn-outline-secondary' : 'btn-secondary' ?>">Tous les mouvements</a>
        <a href="<?= $base . '?alertes=1' . ($ticket ? '&ticket=' . $ticket->id : '') ?>" class="btn <?= $onlyAlerts ? 'btn-secondary' : 'btn-outline-secondary' ?>">Retraits, annulations et corrections</a>
      </div>
      <?php if ($ticket): ?>
      <span class="mr-2">Ticket n° <b><?= BarTicketModel::formatNumber((int) $ticket->number) ?></b> · <?= esc($ticket->client_name) ?></span>
      <a href="<?= $base . ($onlyAlerts ? '?alertes=1' : '') ?>" class="small"><i class="fas fa-times mr-1"></i>tout le service</a>
      <?php endif; ?>
    </div>

    <p class="text-muted small">
      Chaque toucher de la caisse laisse une ligne, qu'on ne peut ni modifier ni effacer. Un retrait juste après l'ajout est en général une faute de frappe corrigée ;
      un retrait fait <?= $late ?> minutes ou plus après l'ajout du produit est marqué <span class="badge badge-warning">tardif</span>. Cliquez sur un numéro de ticket pour ne voir que lui.
    </p>

    <table class="table table-sm table-bordered table-hover">
      <thead class="thead-rbcd">
        <tr><th width="90">Date</th><th width="70">Heure</th><th width="70">Ticket</th><th>Client</th><th>Mouvement</th><th width="95" class="text-right">Montant</th><th width="95" class="text-right">Total ticket</th><th width="130">Appareil</th></tr>
      </thead>
      <tbody>
        <?php foreach ($events as $e):
            $cls = $e->event === 'line_removed' && $e->late ? 'table-warning'
                : ($e->event === 'ticket_cancelled' ? 'table-danger'
                : (in_array($e->event, ['service_opened', 'service_closed', 'bartender_changed'], true) ? 'table-secondary' : ''));
        ?>
        <tr class="<?= $cls ?>">
          <td><?= date('d/m/Y', strtotime($e->created_at)) ?></td>
          <td><?= substr($e->created_at, 11, 8) ?></td>
          <td><?= $e->ticket_id ? '<a href="' . $base . '?ticket=' . $e->ticket_id . '">' . BarTicketModel::formatNumber((int) $e->ticket_number) . '</a>' : '' ?></td>
          <td><?= esc($e->client_name) ?></td>
          <td>
            <?php switch ($e->event):
              case 'line_added': ?>
                <b class="text-success">+1</b> <?= esc($e->product_name) ?>
              <?php break; case 'line_removed': ?>
                <b class="text-danger">−1</b> <?= esc($e->product_name) ?>
                <?php if ($e->minutes_since_added === null): ?>
                  <span class="badge badge-warning">tardif</span> <span class="small text-muted">ajouté avant la mise en route du journal</span>
                <?php elseif ($e->late): ?>
                  <span class="badge badge-warning">tardif</span> <span class="small text-muted"><?= (int) $e->minutes_since_added ?> min après l'ajout</span>
                <?php else: ?>
                  <span class="small text-muted"><?= (int) $e->minutes_since_added ?> min après l'ajout</span>
                <?php endif; ?>
              <?php break; case 'ticket_cancelled': ?>
                <span class="badge badge-danger">Ticket annulé</span> <?= esc($e->detail) ?>
              <?php break; case 'payment_corrected': ?>
                <span class="badge badge-info">Paiement corrigé</span> <span class="small"><?= esc($e->detail) ?></span>
              <?php break; case 'bartender_changed': ?>
                <span class="badge badge-primary">Changement de barman</span> <?= esc($e->detail) ?>
              <?php break; case 'ticket_paid': ?>
                Payé : <?= esc($e->detail) ?>
              <?php break; default: ?>
                <b><?= BarTicketEventModel::EVENTS[$e->event] ?></b><?= $e->detail ? ' · ' . esc($e->detail) : '' ?>
            <?php endswitch; ?>
          </td>
          <td class="text-right"><?= in_array($e->event, ['line_added', 'line_removed', 'ticket_cancelled'], true) ? $sign($e->amount) : ($e->amount !== null && $e->event !== 'service_closed' ? $eur($e->amount) : '') ?></td>
          <td class="text-right"><?= $e->ticket_total !== null ? $eur($e->ticket_total) : '' ?></td>
          <td class="small text-muted"><?= esc((string) $e->device_name) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$events): ?><tr><td colspan="8" class="text-center text-muted">Aucun mouvement<?= $onlyAlerts ? ' de ce type' : '' ?> (le journal existe depuis le 30/11/2026).</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?= $this->endSection() ?>
