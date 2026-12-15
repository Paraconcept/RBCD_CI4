<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Libraries\MemberExport;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MembersExportController extends BaseController
{
    private const SESSION_KEY = 'members_export_prefs';

    public function form(): string
    {
        $export = new MemberExport();
        $prefs  = session()->get(self::SESSION_KEY) ?? [
            'fields' => MemberExport::DEFAULT_FIELDS,
            'status' => 'active',
            'flags'  => [],
            'orient' => 'auto',
        ];

        return view('admin/members/export', [
            'title'       => 'Exporter les membres',
            'breadcrumbs' => [
                ['title' => 'Membres', 'url' => base_url('admin/members')],
                ['title' => 'Exporter'],
            ],
            'groups'   => $export->groups(),
            'statuses' => MemberExport::STATUSES,
            'flagList' => MemberExport::FLAGS,
            'prefs'    => $prefs,
            'year'     => $export->year(),
            'season'   => $export->season(),
        ]);
    }

    public function generate()
    {
        $export = new MemberExport();

        $keys   = $export->sanitize((array) $this->request->getPost('fields'));
        $status = $this->request->getPost('status');
        $status = array_key_exists($status, MemberExport::STATUSES) ? $status : 'active';
        $flags  = (array) $this->request->getPost('flags');
        $orient = in_array($this->request->getPost('orient'), ['auto', 'portrait', 'landscape'], true)
            ? $this->request->getPost('orient') : 'auto';
        $format = $this->request->getPost('format') === 'pdf' ? 'pdf' : 'xlsx';

        if (!$keys) {
            return redirect()->back()->withInput()->with('error', 'Sélectionnez au moins un champ à exporter.');
        }

        session()->set(self::SESSION_KEY, compact('status', 'flags', 'orient') + ['fields' => $keys]);

        $headers  = $export->headers($keys);
        $rows     = $export->rows($keys, $status, $flags);
        $filename = 'membres_RBCD_' . date('Y-m-d');

        if ($format === 'pdf') {
            $landscape = $orient === 'landscape' || ($orient === 'auto' && count($keys) > 6);
            return $this->pdf($headers, $rows, $filename, $landscape, $status, $flags);
        }

        return $this->xlsx($headers, $rows, $filename);
    }

    private function xlsx(array $headers, array $rows, string $filename)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Membres');

        $sheet->fromArray($headers, null, 'A1');
        // Les valeurs sont posées en texte explicite pour que les n° de GSM et
        // n° nationaux ne perdent pas leur 0 initial dans Excel.
        foreach ($rows as $i => $row) {
            foreach ($row as $j => $value) {
                $sheet->setCellValueExplicit([$j + 1, $i + 2], $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            }
        }

        $lastCol = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $header  = "A1:{$lastCol}1";
        $sheet->getStyle($header)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle($header)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
        $sheet->freezePane('A2');
        $sheet->setAutoFilter("A1:{$lastCol}" . (count($rows) + 1));
        for ($c = 1; $c <= count($headers); $c++) {
            $sheet->getColumnDimensionByColumn($c)->setAutoSize(true);
        }

        ob_start();
        (new Xlsx($spreadsheet))->save('php://output');
        $content = ob_get_clean();

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '.xlsx"')
            ->setHeader('Cache-Control', 'max-age=0')
            ->setBody($content);
    }

    private function pdf(array $headers, array $rows, string $filename, bool $landscape, string $status, array $flags)
    {
        $logo = FCPATH . 'assets/images/Ecusson_RBCD.png';

        $subtitle = MemberExport::STATUSES[$status];
        $flagLabels = array_values(array_intersect_key(MemberExport::FLAGS, array_flip($flags)));
        if ($flagLabels) {
            $subtitle .= ' — ' . implode(', ', $flagLabels);
        }

        $html = view('admin/members/export_pdf', [
            'headers'  => $headers,
            'rows'     => $rows,
            'subtitle' => $subtitle,
            'logo'     => is_file($logo) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logo)) : null,
            'small'    => count($headers) > 10,
        ]);

        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', $landscape ? 'landscape' : 'portrait');
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $canvas->page_text(
            $canvas->get_width() - 90, $canvas->get_height() - 24,
            'Page {PAGE_NUM} / {PAGE_COUNT}', null, 7, [0.4, 0.4, 0.4]
        );

        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'inline; filename="' . $filename . '.pdf"')
            ->setBody($dompdf->output());
    }
}
