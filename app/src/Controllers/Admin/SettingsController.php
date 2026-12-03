<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Admin\StructuredForm;
use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\Response;
use GF\Repositories\Settings;
use GF\Core\Edition;
use GF\Services\LegalPages;

final class SettingsController extends Base
{
    public const FIELDS = [
        'site_name' => 'Nome del sito', 'brand' => 'Marchio (logo testuale)', 'tagline' => 'Payoff', 'default_description' => 'Descrizione SEO predefinita',
        'email' => 'Email pubblica', 'email_note' => 'Nota sull’email', 'email_note_url' => 'Link della nota', 'telegram' => 'Telegram (senza @)',
        'location' => 'Località', 'footer_notice' => 'Avviso nel footer', 'admin_email' => 'Email amministrativa',
    ];

    public function index(): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        $socials = Settings::json('socials') ?: [['label' => '', 'url' => '']];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            foreach (self::FIELDS as $k => $label) {
                $v = strip_tags($this->in($k));
                Settings::set($k, str_ends_with($k, '_url') ? safe_url($v) : $v);
            }
            if (Edition::configurable()) {
                foreach (LegalPages::FIELDS as $k => $label) {
                    Settings::set($k, strip_tags($this->in($k)));
                }
                Settings::set('legal_auto', isset($_POST['legal_auto']) ? '1' : '0');
                LegalPages::generate();
            }
            $parsed = StructuredForm::parse($_POST['data'] ?? [], ['socials' => $socials]);
            $list = array_values(array_filter($parsed['socials'], fn ($s) => preg_match('#^https?://#', $s['url'] ?? '')));
            Settings::set('socials', json_encode($list, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            Cache::contentChanged();
            Audit::log('settings.update');
            return $this->back('/admin/impostazioni', 'Impostazioni salvate.');
        }
        return $this->view('settings', [
            'values' => Settings::all(),
            'fields' => self::FIELDS,
            'legal' => Edition::configurable() ? LegalPages::FIELDS : [],
            'socialsForm' => StructuredForm::render(['socials' => $socials]),
        ], 'Impostazioni');
    }

    public function redirects(): Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($del = (int) ($_POST['delete'] ?? 0)) {
                DB::run('DELETE FROM gf_redirects WHERE id = ?', [$del]);
                Audit::log('redirect.delete', "#$del");
                return $this->back('/admin/redirect', 'Regola eliminata.');
            }
            $source = '/' . trim($this->in('source'), '/') . '/';
            $code = in_array((int) $this->in('code'), [301, 302, 410], true) ? (int) $this->in('code') : 301;
            $target = $this->in('target');
            if ($source === '//' || ($code !== 410 && !preg_match('#^(/|https?://)#', $target))) {
                return $this->back('/admin/redirect', 'Origine o destinazione non valida.', 'error');
            }
            DB::run('INSERT INTO gf_redirects (source, target, code, created_at) VALUES (?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE target = VALUES(target), code = VALUES(code)', [$source, $code === 410 ? null : $target, $code]);
            Cache::contentChanged();
            Audit::log('redirect.save', "$source → $target ($code)");
            return $this->back('/admin/redirect', 'Regola salvata.');
        }
        return $this->view('redirects', ['rows' => DB::all('SELECT * FROM gf_redirects ORDER BY source')], 'Redirect');
    }
}
