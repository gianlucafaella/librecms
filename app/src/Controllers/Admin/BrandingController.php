<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\MediaStore;
use GF\Core\Response;
use GF\Repositories\Settings;
use GF\Services\Branding;

/**
 * LibreCMS → Aspetto: nome del sito, logo, favicon e colori, senza toccare il codice (solo amministratori).
 * Logo e favicon passano da MediaStore (tipo dal contenuto, ricodifica, niente SVG caricati: possono contenere script).
 */
final class BrandingController extends Base
{
    public function index(): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = [];
            $name = trim(strip_tags($this->in('site_name')));
            if ($name === '') {
                $errors[] = 'Il nome del sito è obbligatorio.';
            }
            $colors = [];
            foreach (['brand_primary' => 'principale', 'brand_accent' => 'secondario'] as $k => $label) {
                $v = $this->in($k);
                if ($v !== '' && Branding::color($v) === null) {
                    $errors[] = "Colore $label non valido: usa il formato #RRGGBB.";
                }
                $colors[$k] = Branding::color($v) ?? '';
            }
            $files = [];
            foreach (['logo' => 'brand_logo', 'favicon' => 'brand_favicon'] as $field => $setting) {
                $f = $_FILES[$field] ?? null;
                if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                [$id, $err] = MediaStore::store((string) $f['tmp_name'], (string) $f['name'], (int) $f['error']);
                $path = $id ? (string) DB::value('SELECT path FROM gf_media WHERE id = ?', [$id]) : '';
                $mime = $id ? (string) DB::value('SELECT mime FROM gf_media WHERE id = ?', [$id]) : '';
                if (!$id || !str_starts_with($mime, 'image/')) {
                    $errors[] = ($field === 'logo' ? 'Logo' : 'Favicon') . ': ' . ($err ?? 'carica un’immagine PNG, JPEG o WebP.');
                    continue;
                }
                $files[$setting] = $path;
            }
            if ($errors) {
                return $this->back('/admin/aspetto', implode(' ', $errors), 'error');
            }
            Settings::set('site_name', $name);
            foreach ($colors + $files as $k => $v) {
                Settings::set($k, $v);
            }
            foreach (['logo' => 'brand_logo', 'favicon' => 'brand_favicon'] as $field => $setting) {
                if (!empty($_POST['reset_' . $field])) {
                    Settings::set($setting, '');
                }
            }
            Cache::contentChanged();
            Audit::log('branding.update', $name);
            return $this->back('/admin/aspetto', 'Aspetto aggiornato.');
        }
        return $this->view('branding', [
            'name' => Settings::get('site_name'),
            'primary' => Branding::primary(), 'accent' => Branding::accent(),
            'logo' => Branding::logo(), 'favicon' => Branding::favicon(),
            'customLogo' => Settings::get('brand_logo') !== '', 'customFavicon' => Settings::get('brand_favicon') !== '',
        ], 'Aspetto');
    }
}
