<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Models\BarProductModel;
use App\Models\BarServiceModel;
use App\Models\BarTicketModel;
use App\Models\SiteSettingModel;

/**
 * Réglages de la caisse du bar : numéro du premier ticket, pour continuer la numérotation des tickets papier,
 * fond de caisse et photos des produits sur les touches.
 */
class BarSettingsController extends BaseController
{
    private const MAX_NUMBER = 99999999;

    public function index(): string
    {
        $tickets = new BarTicketModel();
        $year    = $this->ticketYear();

        return view('admin/bar_settings/index', [
            'title'       => 'Caisse — Paramètres',
            'breadcrumbs' => [['title' => 'Caisse'], ['title' => 'Paramètres']],
            'start'       => BarTicketModel::startNumber($year),
            'last'        => $tickets->lastNumber($year),
            'next'        => $tickets->nextNumber($year, false),
            'year'        => $year,
            'showImages'  => BarProductModel::showImages(),
            'float'       => BarServiceModel::openingFloat(),
            'openService' => (new BarServiceModel())->getOpen(),
        ]);
    }

    public function save()
    {
        $raw = trim((string) $this->request->getPost('ticket_start'));
        if (!ctype_digit($raw) || (int) $raw < 1 || (int) $raw > self::MAX_NUMBER) {
            return redirect()->back()->withInput()->with('error', 'Le numéro du premier ticket doit être un nombre entier entre 1 et ' . number_format(self::MAX_NUMBER, 0, ',', '.') . '.');
        }

        $start = (int) $raw;
        $year     = $this->ticketYear();
        $settings = new SiteSettingModel();
        $settings->setSetting(BarTicketModel::START_SETTING, $start);
        $settings->setSetting(BarTicketModel::START_YEAR_SETTING, $year);

        $tickets = new BarTicketModel();
        $last    = $tickets->lastNumber($year);
        $next    = BarTicketModel::formatNumber($tickets->nextNumber($year, false));
        if ($start <= $last) {
            return redirect()->to(base_url('admin/caisse/parametres'))->with('warning',
                'Enregistré, mais les numéros jusqu\'à ' . BarTicketModel::formatNumber($last) . ' sont déjà utilisés : le prochain ticket sera le n° ' . $next . '.');
        }

        return redirect()->to(base_url('admin/caisse/parametres'))->with('success', 'Enregistré : le prochain ticket sera le n° ' . $next . '.');
    }

    /** Année de la numérotation en cours : celle du service ouvert, sinon l'année civile. */
    private function ticketYear(): int
    {
        $open = (new BarServiceModel())->getOpen();
        return (int) substr($open->service_date ?? date('Y-m-d'), 0, 4);
    }

    public function saveFloat()
    {
        $raw = str_replace([' ', ','], ['', '.'], trim((string) $this->request->getPost('opening_float')));
        if (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > BarServiceModel::MAX_FLOAT || round((float) $raw, 2) != (float) $raw) {
            return redirect()->back()->withInput()->with('error', 'Le fond de caisse doit être un montant entre 0 et ' . number_format(BarServiceModel::MAX_FLOAT, 0, ',', '.') . ' €, au centime près.');
        }

        $float = round((float) $raw, 2);
        (new SiteSettingModel())->setSetting(BarServiceModel::FLOAT_SETTING, number_format($float, 2, '.', ''));

        return redirect()->to(base_url('admin/caisse/parametres'))->with('success',
            'Enregistré : le fond de caisse attendu est de ' . number_format($float, 2, ',', ' ') . ' € à partir du prochain service.');
    }

    public function saveImages()
    {
        $show = $this->request->getPost('show_images') ? 1 : 0;
        (new SiteSettingModel())->setSetting(BarProductModel::IMAGES_SETTING, $show);

        return redirect()->to(base_url('admin/caisse/parametres'))->with('success',
            $show ? 'Les photos des produits sont affichées sur les touches de la caisse.' : 'Les touches de la caisse sont affichées sans photo.');
    }
}
