<?php
use App\Models\BarServiceModel;
use App\Models\BarTicketModel;
use App\Models\BarTicketPaymentModel;

// Récapitulatif d'enveloppe sur l'imprimante thermique du bar (rouleau 80 mm, 72 mm imprimables), en noir seulement
$eur    = static fn ($n): string => number_format((float) $n, 2, ',', ' ') . ' €';
$fmt    = static fn (?string $dt): string => $dt ? substr($dt, 11, 5) : '—';
$s      = $summary;
$days   = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
$months = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$ts     = strtotime($service->service_date);
$date   = ucfirst($days[(int) date('w', $ts)]) . ' ' . date('j', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts);
$closed = $service->status === 'closed';
$upper  = static fn (?string $n): string => mb_strtoupper((string) ($n ?: '—'), 'UTF-8');
$short  = static function (string $name): string {
    $parts = explode(' ', $name, 2);
    return isset($parts[1]) ? $parts[0] . ' ' . mb_substr($parts[1], 0, 1) . '.' : $name;
};
$num = static fn ($n): string => str_replace(' €', '', number_format((float) $n, 2, ',', ' ') . ' €');
// Mode de paiement d'un ticket, en toutes lettres sous le nom du client
$mode = static function (object $t, array $parts) use ($num): string {
    $tip = BarTicketPaymentModel::tips($parts);
    if (count($parts) < 2) {
        return ($t->payment_method === 'bancontact' ? 'Bancontact' : 'Espèces') . ($tip > 0 ? ' + ' . $num($tip) . ' pourboire' : '');
    }
    $by = [];
    foreach ($parts as $p) {
        $by[$p->method] = ($by[$p->method] ?? 0) + (float) $p->amount + (float) $p->tip;
    }
    $txt = [];
    foreach (['cash' => 'esp.', 'bancontact' => 'BC'] as $m => $abbr) {
        if (isset($by[$m])) {
            $txt[] = $num($by[$m]) . ' ' . $abbr;
        }
    }
    return 'Partagé : ' . implode(' + ', $txt) . ($tip > 0 ? ' (dont ' . $num($tip) . ' pourb.)' : '');
};
$cancelled = array_values(array_filter($tickets, static fn ($t) => $t->status === 'cancelled'));
$plural    = static fn (int $n, string $w): string => $n . ' ' . $w . ($n > 1 ? 's' : '');
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Récapitulatif <?= esc($service->envelope_code) ?> · ticket</title>
<style>
@page { size: 204pt 297mm; margin: 0; }
* { box-sizing: border-box; }
body { font-family: Arial, Helvetica, sans-serif; font-size: 9.5pt; color: #000; margin: 0; background: #ebeaf2; }
.ticket { background: #fff; width: 80mm; margin: 20px auto; padding: 4mm 4mm 6mm; }
.c { text-align: center; }
.logo { width: 17mm; filter: grayscale(1) contrast(1.3); }
.club { font-size: 12.5pt; font-weight: bold; margin-top: 1.5mm; }
.addr { font-size: 8pt; line-height: 1.3; }
.rule { border-top: 1px dashed #000; margin: 2.5mm 0; }
.rule2 { border-top: 2px solid #000; margin: 3mm 0 2.5mm; }
.env { background: #000; color: #fff; text-align: center; padding: 2.5mm 1mm 3mm; margin: 2.5mm 0 1.5mm; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
.env .t { font-size: 7.5pt; letter-spacing: .6pt; text-transform: uppercase; }
.env .code { font-size: 25pt; font-weight: bold; letter-spacing: .5pt; margin-top: .5mm; }
.when { text-align: center; font-size: 8.8pt; }
.when span { white-space: nowrap; }
table { width: 100%; border-collapse: collapse; }
td { padding: .7mm 0; vertical-align: top; }
.r { text-align: right; white-space: nowrap; padding-left: 2mm; }
.rw { text-align: right; padding-left: 2mm; }
/* Libellé toujours sur une ligne ; une valeur trop longue (nom du barman, liste des tickets annulés) passe à la ligne */
.kv td:first-child { white-space: nowrap; }
.b { font-weight: bold; }
.s { font-size: 7.8pt; }
.h { font-size: 8pt; text-transform: uppercase; letter-spacing: .6pt; margin-bottom: 1mm; }
.sum td { font-weight: bold; }
.cash { border: 2px solid #000; text-align: center; padding: 2.5mm 1mm 3mm; margin: 3mm 0 1mm; }
.cash .t { font-size: 7.8pt; letter-spacing: .5pt; text-transform: uppercase; }
.cash .big { font-size: 24pt; font-weight: bold; margin-top: 1mm; }
.sales td { padding: .45mm 0; font-size: 8.6pt; }
.sales .tot td { font-weight: bold; border-top: 1px solid #000; padding-top: 1mm; }
.tk td { padding: .8mm 0 .6mm; font-size: 8.6pt; border-bottom: .5px dotted #000; }
.tk td.n { width: 10mm; font-weight: bold; }
.tk td.h5 { width: 10mm; }
.tk .m { display: block; font-size: 7.6pt; }
.tk tr.x .who { text-decoration: line-through; }
.fill td { padding-top: 6mm; white-space: nowrap; }
.fill td.line { border-bottom: 1px dotted #000; width: 62%; }
.foot { text-align: center; font-size: 7.8pt; line-height: 1.35; }
.toolbar { position: sticky; top: 0; display: flex; gap: 10px; justify-content: center; padding: 12px; background: #0b1020; }
.toolbar button, .toolbar a { font: bold 16px Arial, sans-serif; padding: 14px 26px; border-radius: 10px; border: 0; cursor: pointer; text-decoration: none; }
.toolbar .print { background: #1c447c; color: #fff; }
.toolbar .back { background: #fff; color: #121826; }
@media print {
    body { background: #fff; }
    /* Rouleau 80 mm : 204 pt (71,97 mm) imprimables, largeur maximale du pilote POS-80 ; 1,5 mm de sécurité sur les côtés */
    .ticket { margin: 0; width: 204pt; padding-left: 1.5mm; padding-right: 1.5mm; }
    .toolbar { display: none; }
}
</style>
</head>
<body>
<div class="toolbar">
    <button class="print" type="button" onclick="window.print()">Imprimer</button>
    <a class="back" href="<?= base_url('caisse') ?>">Retour à la caisse</a>
</div>
<div class="ticket" id="ticket">
    <div class="c">
        <img class="logo" src="<?= base_url('assets/images/Ecusson_RBCD.png') ?>" alt="">
        <div class="club">Royal Billard Club Disonais</div>
        <div class="addr">Chalet de Bonvoisin · Av. Reine Élisabeth 46B<br>4820 Dison</div>
    </div>
    <div class="rule"></div>
    <div class="env">
        <div class="t">Récapitulatif du service · enveloppe</div>
        <div class="code"><?= esc($service->envelope_code) ?></div>
    </div>
    <?php // Un mercredi après-midi ne tient pas sur 72 mm : la période passe alors à la ligne, d'un bloc ?>
    <div class="when"><span><?= esc($date) ?> ·</span> <span><b><?= BarServiceModel::periodLabel($service->period) ?></b></span></div>
    <div class="rule"></div>

    <table class="kv">
        <tr><td>Ouvert par</td><td class="rw"><b><?= esc($upper($service->bartender_name)) ?></b>&nbsp;·&nbsp;<?= $fmt($service->opened_at) ?></td></tr>
        <?php foreach (array_slice($service->shifts, 1) as $sh): ?>
        <tr><td>Relais</td><td class="rw"><b><?= esc($upper($sh->member_name)) ?></b>&nbsp;·&nbsp;<?= $fmt($sh->started_at) ?></td></tr>
        <?php endforeach; ?>
        <tr><td>Clôturé par</td><td class="rw"><b><?= esc($upper($service->closer_name)) ?></b>&nbsp;·&nbsp;<?= $fmt($service->closed_at) ?></td></tr>
        <?php // Fond de caisse compté à l'ouverture → à la clôture ; un montant différent du fond habituel est signalé
        $floats = [];
        foreach (['opening_float', 'closing_float'] as $col) {
            if ($service->$col !== null) {
                $ok = abs((float) $service->$col - BarServiceModel::expectedFloat($service)) < 0.005;
                $floats[] = $eur((float) $service->$col) . ($ok ? '' : ' (≠)');
            }
        }
        if ($floats): ?>
        <tr><td>Fond de caisse</td><td class="r b"><?= implode(' → ', $floats) ?></td></tr>
        <?php endif; ?>
        <tr><td>Tickets n°</td><td class="r"><?= $s['first_number'] ? BarTicketModel::formatNumber($s['first_number']) . ' à ' . BarTicketModel::formatNumber($s['last_number']) : '—' ?></td></tr>
        <tr><td>Tickets validés</td><td class="r b"><?= $s['paid'] ?></td></tr>
        <tr><td>Tickets annulés</td><td class="rw b"><?= $s['cancelled'] ?><?= $cancelled ? ' <span class="s">(' . implode(', ', array_map(static fn ($t) => BarTicketModel::formatNumber((int) $t->number), $cancelled)) . ')</span>' : '' ?></td></tr>
        <?php // Journal de la caisse : produits retirés longtemps après leur ajout, annulations de tickets non vides ?>
        <tr><td>Retraits tardifs</td><td class="r b"><?= $alerts['late'] ?><?= $alerts['late'] ? ' (−' . $eur($alerts['late_amount']) . ')' : '' ?></td></tr>
        <tr><td>Annulations</td><td class="r b"><?= $alerts['cancelled'] ?><?= $alerts['cancelled'] ? ' (−' . $eur($alerts['cancelled_amount']) . ')' : '' ?></td></tr>
    </table>
    <div class="rule"></div>

    <div class="h">Par mode de paiement</div>
    <table>
        <tr><td>Espèces <span class="s">(<?= $plural($s['cash_count'], 'paiement') ?>)</span></td><td class="r"><?= $eur($s['cash']) ?></td></tr>
        <tr><td>Bancontact SumUp <span class="s">(<?= $s['bancontact_count'] ?>)</span></td><td class="r"><?= $eur($s['bancontact']) ?></td></tr>
        <?php if ($s['split']): ?>
        <tr><td colspan="2" class="s">dont <?= $plural($s['split'], 'ticket') ?> partagé<?= $s['split'] > 1 ? 's' : '' ?> entre plusieurs payeurs</td></tr>
        <?php endif; ?>
        <tr class="sum"><td>Total des ventes</td><td class="r"><?= $eur($s['sales']) ?></td></tr>
        <?php if ($s['surplus'] > 0): ?>
        <tr><td>Arrondis <span class="s">(parts en plus)</span></td><td class="r"><?= $eur($s['surplus']) ?></td></tr>
        <?php endif; ?>
        <?php if ($s['tips'] > 0): ?>
        <tr><td>Pourboires SumUp <span class="s">(dans Bancontact)</span></td><td class="r"><?= $eur($s['tips']) ?></td></tr>
        <?php endif; ?>
        <?php if ($s['surplus'] > 0 || $s['tips'] > 0): ?>
        <tr class="sum"><td>Total encaissé</td><td class="r"><?= $eur($s['total']) ?></td></tr>
        <?php endif; ?>
    </table>
    <div class="cash">
        <div class="t">Espèces attendues dans l'enveloppe</div>
        <div class="big"><?= $eur($s['cash']) ?></div>
    </div>
    <div class="rule"></div>

    <div class="h">Ventilation TVA des ventes</div>
    <table>
        <?php // Les gougouilles (G) sont comptées avec le bar : deux lignes seulement sur le ticket ?>
        <tr><td>21 % B (bar)</td><td class="r"><?= $eur($s['vat_b'] + $s['vat_g']) ?></td></tr>
        <tr><td>21 % D (divers)</td><td class="r"><?= $eur($s['vat_d']) ?></td></tr>
    </table>
    <div class="rule"></div>

    <div class="h">Détail des ventes payées</div>
    <table class="sales">
        <?php foreach ($sales as $r): ?>
        <tr><td><?= (int) $r->quantity ?> × <?= esc($r->product_name) ?></td><td class="r"><?= $eur($r->amount) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$sales): ?><tr><td colspan="2">Aucune vente.</td></tr><?php endif; ?>
        <tr class="tot"><td>Total</td><td class="r"><?= $eur($s['sales']) ?></td></tr>
    </table>
    <div class="rule"></div>

    <div class="h">Tickets du service</div>
    <table class="tk">
        <?php foreach ($tickets as $t): $x = $t->status !== 'paid'; ?>
        <tr class="<?= $x ? 'x' : '' ?>">
            <td class="n"><?= BarTicketModel::formatNumber((int) $t->number) ?></td>
            <td class="h5"><?= $fmt($t->paid_at ?? $t->cancelled_at ?? $t->opened_at) ?></td>
            <td><span class="who"><?= esc($short($t->client_name)) ?></span>
                <span class="m"><?= $t->status === 'paid' ? esc($mode($t, $payments[(int) $t->id] ?? [])) : ($t->status === 'cancelled' ? 'Annulé' . ($t->cancel_reason ? ' · ' . esc($t->cancel_reason) : '') : 'Ouvert') ?></span></td>
            <td class="r"><?= $t->status === 'paid' ? $eur($t->total) : '—' ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if (!$tickets): ?><tr><td colspan="4">Aucun ticket.</td></tr><?php endif; ?>
    </table>

    <div class="rule2"></div>
    <div class="h">À remplir par le barman</div>
    <table class="fill">
        <tr><td>Montant trouvé</td><td class="line"></td></tr>
        <tr><td>Écart</td><td class="line"></td></tr>
        <tr><td>Date</td><td class="line"></td></tr>
    </table>
    <div class="rule"></div>
    <div class="foot">Imprimé le <?= date('d/m/Y à H:i') ?><?= $closed ? ' · service clôturé,<br>plus aucun ticket ne peut y être ajouté ou modifié.' : ' · <b>service encore ouvert</b> : chiffres provisoires.' ?></div>
</div>
<script>
// Rouleau : une seule page, exactement de la hauteur du ticket (pas de papier perdu, pas de coupure au milieu)
(function () {
    const fit = () => {
        const mm = Math.ceil(document.getElementById('ticket').getBoundingClientRect().height * 25.4 / 96) + 2;
        const st = document.getElementById('pageSize') || document.head.appendChild(Object.assign(document.createElement('style'), { id: 'pageSize' }));
        st.textContent = '@page { size: 204pt ' + mm + 'mm; margin: 0; }';
    };
    window.addEventListener('beforeprint', fit);
    window.addEventListener('load', () => { fit(); <?= empty($noAutoPrint) ? 'setTimeout(() => window.print(), 300);' : '' ?> });
<?php if (empty($noAutoPrint)): ?>
    // Retour direct à la caisse après l'impression. Sur Android, la fenêtre d'impression masque la page :
    // on attend qu'elle redevienne visible pour ne pas interrompre l'envoi du ticket à l'imprimante.
    let leaving = false;
    const back = () => {
        if (leaving) return;
        if (document.visibilityState !== 'visible') { document.addEventListener('visibilitychange', back, { once: true }); return; }
        leaving = true;
        location.href = document.querySelector('.toolbar .back').href;
    };
    window.addEventListener('afterprint', () => setTimeout(back, 1000));
<?php endif; ?>
})();
</script>
</body>
</html>
