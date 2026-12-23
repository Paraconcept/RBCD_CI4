<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\BarRegister;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Exports de la caisse pour le trésorier : une semaine (dimanche → samedi) ou un mois civil, en PDF ou en Excel.
 * Les services sont rattachés à leur date de service, pas à l'heure de clôture.
 */
class BarExportsController extends BaseController
{
    private const MONTHS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    // Tout est à 21 % depuis le 01/07/2026 : le bar et les gougouilles ne se distinguent plus dans les exports
    private const VAT_RATE = 21;

    public function index(): string
    {
        $dates = array_column(db_connect()->query('SELECT DISTINCT service_date FROM bar_services')->getResultArray(), 'service_date');

        $defaultWeek  = $this->weekStart(date('Y-m-d', strtotime('-7 days')));
        $defaultMonth = date('Y-m', strtotime('first day of last month'));

        // La période par défaut figure toujours dans la liste, même sans service
        $weeks  = [$defaultWeek => true];
        $months = [$defaultMonth => true];
        foreach ($dates as $d) {
            $weeks[$this->weekStart($d)] = true;
            $months[substr($d, 0, 7)]    = true;
        }
        krsort($weeks);
        krsort($months);

        return view('admin/bar_exports/index', [
            'title'        => 'Caisse — Exports',
            'breadcrumbs'  => [['title' => 'Caisse'], ['title' => 'Exports']],
            'weeks'        => array_map(fn ($s) => ['value' => $s, 'label' => $this->weekLabel($s)], array_keys($weeks)),
            'months'       => array_map(fn ($m) => ['value' => $m, 'label' => $this->monthLabel($m)], array_keys($months)),
            'defaultWeek'  => $defaultWeek,
            'defaultMonth' => $defaultMonth,
        ]);
    }

    public function week(string $format)
    {
        $start = $this->validDate($this->request->getGet('week'));
        if ($start === null) {
            return redirect()->to(base_url('admin/caisse/exports'))->with('error', 'Choisissez une semaine.');
        }
        $start = $this->weekStart($start);
        $end   = date('Y-m-d', strtotime($start . ' +6 days'));

        return $this->output($format, $this->weekLabel($start), 'semaine_' . $start, $start, $end);
    }

    public function month(string $format)
    {
        $month = (string) $this->request->getGet('month');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return redirect()->to(base_url('admin/caisse/exports'))->with('error', 'Choisissez un mois.');
        }
        $start = $month . '-01';
        $end   = date('Y-m-t', strtotime($start));

        return $this->output($format, ucfirst($this->monthLabel($month)), 'mois_' . $month, $start, $end);
    }

    private function output(string $format, string $title, string $file, string $from, string $to)
    {
        $data = $this->collect($from, $to);

        return $format === 'pdf'
            ? $this->pdf($title, $file, $data)
            : $this->xls($title, $file, $data);
    }

    /** Un service par ligne (chiffres recalculés à partir des tickets, donc exacts même si le service est encore ouvert) + ventes par produit. */
    private function collect(string $from, string $to): array
    {
        $services = db_connect()->table('bar_services s')
            ->select("s.*, CONCAT(b.last_name, ' ', b.first_name) AS bartender_name", false)
            ->join('members b', 'b.id = s.bartender_member_id', 'left')
            ->where('s.service_date >=', $from)->where('s.service_date <=', $to)
            ->orderBy('s.service_date')->orderBy('s.number')
            ->get()->getResultObject();

        $register = new BarRegister();
        $tot      = ['paid' => 0, 'cancelled' => 0, 'cash' => 0.0, 'bancontact' => 0.0, 'total' => 0.0, 'tips' => 0.0, 'sales' => 0.0];
        $products = [];
        $rows     = [];
        $open     = 0;

        foreach ($services as $s) {
            $sum = $register->summary((int) $s->id);
            if ($s->status === 'open') {
                $open++;
            }
            $rows[] = ['service' => $s, 'sum' => $sum];
            foreach (array_keys($tot) as $k) {
                $tot[$k] += $sum[$k];
            }
            foreach ($register->salesByProduct((int) $s->id) as $p) {
                $key = $p->category . '|' . $p->product_name . '|' . $p->unit_price;
                $products[$key] ??= ['category' => $p->category, 'name' => $p->product_name, 'price' => (float) $p->unit_price, 'qty' => 0, 'amount' => 0.0];
                $products[$key]['qty']    += (int) $p->quantity;
                $products[$key]['amount'] += (float) $p->amount;
            }
        }
        usort($products, static fn ($a, $b) => [$a['category'], $a['name']] <=> [$b['category'], $b['name']]);
        foreach ($tot as $k => $v) {
            $tot[$k] = is_float($v) ? round($v, 2) : $v;
        }

        return ['rows' => $rows, 'totals' => $tot, 'products' => $products, 'open' => $open, 'from' => $from, 'to' => $to];
    }

    private static function vat(float $sales): float
    {
        return round($sales * self::VAT_RATE / (100 + self::VAT_RATE), 2);
    }

    private function pdf(string $title, string $file, array $d)
    {
        $eur = static fn (float $n): string => number_format($n, 2, ',', ' ') . ' €';
        $t   = $d['totals'];

        $css = 'body{font-family:DejaVu Sans,sans-serif;font-size:8pt;color:#222;margin:0;padding:8px}'
             . 'table{width:100%;border-collapse:collapse;margin-bottom:12px}td,th{padding:3px 5px;border:1px solid #ddd}'
             . '.hdr{background:#1F3864;color:#fff;font-size:12pt;font-weight:bold;text-align:center;padding:6px}'
             . '.sub{color:#555;font-style:italic;padding:3px 0 8px}th{background:#2E75B6;color:#fff}'
             . '.tot td{background:#F2F2F2;font-weight:bold}.r{text-align:right}.sec{font-weight:bold;font-size:10pt;margin:6px 0 3px}'
             . '.warn{color:#C0392B;font-size:7.5pt}';

        $h  = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>' . $css . '</style></head><body>';
        $h .= '<div class="hdr">CAISSE DU BAR — RBC DISONAIS</div>';
        $h .= '<div class="sub">' . esc($title) . ' · du ' . date('d/m/Y', strtotime($d['from'])) . ' au ' . date('d/m/Y', strtotime($d['to'])) . ' · exporté le ' . date('d/m/Y') . '</div>';

        if (!$d['rows']) {
            $h .= '<p>Aucun service sur cette période.</p></body></html>';
            return $this->stream($h, $file, 'portrait');
        }

        $h .= '<div class="sec">Services</div><table><tr><th>Date</th><th>Enveloppe</th><th>Barman</th><th class="r">Payés</th><th class="r">Annulés</th>'
            . '<th class="r">Espèces</th><th class="r">Bancontact</th><th class="r">Encaissé</th><th class="r">dont pourb.</th><th class="r">Ventes</th><th class="r">dont TVA 21 %</th></tr>';
        foreach ($d['rows'] as $r) {
            $s = $r['service'];
            $x = $r['sum'];
            $h .= '<tr><td>' . date('d/m/Y', strtotime($s->service_date)) . '</td><td>' . esc($s->envelope_code) . ($s->status === 'open' ? ' <span class="warn">(non clôturé)</span>' : '') . '</td>'
                . '<td>' . esc(trim((string) $s->bartender_name)) . '</td><td class="r">' . $x['paid'] . '</td><td class="r">' . $x['cancelled'] . '</td>'
                . '<td class="r">' . $eur($x['cash']) . '</td><td class="r">' . $eur($x['bancontact']) . '</td><td class="r">' . $eur($x['total']) . '</td>'
                . '<td class="r">' . $eur($x['tips']) . '</td><td class="r">' . $eur($x['sales']) . '</td><td class="r">' . $eur(self::vat($x['sales'])) . '</td></tr>';
        }
        $h .= '<tr class="tot"><td colspan="3">TOTAL</td><td class="r">' . $t['paid'] . '</td><td class="r">' . $t['cancelled'] . '</td>'
            . '<td class="r">' . $eur($t['cash']) . '</td><td class="r">' . $eur($t['bancontact']) . '</td><td class="r">' . $eur($t['total']) . '</td>'
            . '<td class="r">' . $eur($t['tips']) . '</td><td class="r">' . $eur($t['sales']) . '</td><td class="r">' . $eur(self::vat($t['sales'])) . '</td></tr></table>';
        if ($d['open']) {
            $h .= '<p class="warn">' . $d['open'] . ' service(s) non clôturé(s) : chiffres provisoires.</p>';
        }

        if ($d['products']) {
            $h .= '<div class="sec">Ventes par produit</div><table><tr><th>Catégorie</th><th>Produit</th><th class="r">Prix</th><th class="r">Quantité</th><th class="r">Montant</th></tr>';
            foreach ($d['products'] as $p) {
                $h .= '<tr><td>' . esc($p['category']) . '</td><td>' . esc($p['name']) . '</td><td class="r">' . $eur($p['price']) . '</td><td class="r">' . $p['qty'] . '</td><td class="r">' . $eur($p['amount']) . '</td></tr>';
            }
            $h .= '<tr class="tot"><td colspan="3">TOTAL</td><td class="r">' . array_sum(array_column($d['products'], 'qty')) . '</td><td class="r">' . $eur($t['sales']) . '</td></tr></table>';
        }
        $h .= '<p class="sub">Encaissé = espèces + Bancontact, pourboires compris. Ventes = tickets payés, hors pourboires et arrondis.</p></body></html>';

        return $this->stream($h, $file, 'landscape');
    }

    private function stream(string $html, string $file, string $orientation)
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="caisse_' . $file . '.pdf"')
            ->setBody($dompdf->output());
    }

    private function xls(string $title, string $file, array $d)
    {
        $t  = $d['totals'];
        $sp = new Spreadsheet();
        $ws = $sp->getActiveSheet()->setTitle('Services');

        $head = ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1F3864']]];
        $tot  = ['font' => ['bold' => true], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']]];
        $eur  = '#,##0.00" €"';

        $ws->setCellValue('A1', 'CAISSE DU BAR — RBC DISONAIS');
        $ws->mergeCells('A1:K1');
        $ws->getStyle('A1')->applyFromArray($head);
        $ws->setCellValue('A2', $title . ' · du ' . date('d/m/Y', strtotime($d['from'])) . ' au ' . date('d/m/Y', strtotime($d['to'])) . ' · exporté le ' . date('d/m/Y'));
        $ws->mergeCells('A2:K2');

        $cols = ['Date', 'Enveloppe', 'Barman', 'Tickets payés', 'Annulés', 'Espèces', 'Bancontact', 'Encaissé', 'dont pourboires', 'Ventes', 'dont TVA 21 %'];
        foreach ($cols as $i => $c) {
            $ws->setCellValue([$i + 1, 4], $c);
        }
        $ws->getStyle('A4:K4')->applyFromArray($head);

        $row = 5;
        foreach ($d['rows'] as $r) {
            $s = $r['service'];
            $x = $r['sum'];
            $ws->fromArray([
                date('d/m/Y', strtotime($s->service_date)),
                $s->envelope_code . ($s->status === 'open' ? ' (non clôturé)' : ''),
                trim((string) $s->bartender_name),
                $x['paid'], $x['cancelled'], $x['cash'], $x['bancontact'], $x['total'], $x['tips'], $x['sales'], self::vat($x['sales']),
            ], null, 'A' . $row);
            $row++;
        }
        $last = $row - 1;
        $ws->fromArray(['TOTAL', '', '', $t['paid'], $t['cancelled'], $t['cash'], $t['bancontact'], $t['total'], $t['tips'], $t['sales'], self::vat($t['sales'])], null, 'A' . $row);
        $ws->getStyle("A{$row}:K{$row}")->applyFromArray($tot);
        $ws->getStyle("F5:K{$row}")->getNumberFormat()->setFormatCode($eur);
        $ws->getStyle("D5:E{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        foreach (range('A', 'K') as $c) {
            $ws->getColumnDimension($c)->setWidth($c === 'C' ? 26 : 15);
        }
        if ($d['open']) {
            $ws->setCellValue('A' . ($row + 2), $d['open'] . ' service(s) non clôturé(s) : chiffres provisoires.');
        }

        $pr = $sp->createSheet()->setTitle('Produits');
        foreach (['Catégorie', 'Produit', 'Prix', 'Quantité', 'Montant'] as $i => $c) {
            $pr->setCellValue([$i + 1, 1], $c);
        }
        $pr->getStyle('A1:E1')->applyFromArray($head);
        $row = 2;
        foreach ($d['products'] as $p) {
            $pr->fromArray([$p['category'], $p['name'], $p['price'], $p['qty'], round($p['amount'], 2)], null, 'A' . $row++);
        }
        $pr->fromArray(['TOTAL', '', '', array_sum(array_column($d['products'], 'qty')), $t['sales']], null, 'A' . $row);
        $pr->getStyle("A{$row}:E{$row}")->applyFromArray($tot);
        $pr->getStyle("C2:C{$row}")->getNumberFormat()->setFormatCode($eur);
        $pr->getStyle("E2:E{$row}")->getNumberFormat()->setFormatCode($eur);
        foreach (['A' => 22, 'B' => 28, 'C' => 12, 'D' => 12, 'E' => 14] as $c => $w) {
            $pr->getColumnDimension($c)->setWidth($w);
        }
        $sp->setActiveSheetIndex(0);

        ob_start();
        (new Xlsx($sp))->save('php://output');

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="caisse_' . $file . '.xlsx"')
            ->setBody(ob_get_clean());
    }

    private function validDate(?string $d): ?string
    {
        return $d && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) ? $d : null;
    }

    /** Dimanche de la semaine contenant la date. */
    private function weekStart(string $date): string
    {
        return date('Y-m-d', strtotime($date . ' -' . date('w', strtotime($date)) . ' days'));
    }

    private function weekLabel(string $start): string
    {
        return 'Semaine du ' . date('d/m/Y', strtotime($start)) . ' au ' . date('d/m/Y', strtotime($start . ' +6 days'));
    }

    private function monthLabel(string $ym): string
    {
        return self::MONTHS[(int) substr($ym, 5, 2) - 1] . ' ' . substr($ym, 0, 4);
    }
}
