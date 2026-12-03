<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Auth;
use GF\Core\Edition;
use GF\Core\Response;
use GF\Repositories\Settings;

/**
 * LibreCMS: presentazione guidata del pannello. Si apre da sola al primo accesso dopo l'installazione
 * (impostazione welcome = pending, scritta dall'installer) e resta consultabile da «Guida».
 */
final class WelcomeController extends Base
{
    public const SLIDES = ['Benvenuto', 'Il tuo pannello', 'Primi passi', 'Sicurezza e aggiornamenti', 'Collega Claude Code'];

    /** Al primo accesso dell'amministratore la dashboard porta qui. */
    public static function pending(): bool
    {
        return Edition::configurable() && Auth::isAdmin() && Settings::get('welcome') === 'pending';
    }

    public function index(): Response
    {
        if (!Auth::isAdmin() || !Edition::configurable()) {
            return $this->forbidden();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            Settings::set('welcome', 'done');
            return $this->back('/admin', 'Buon lavoro! Riapri la presentazione quando vuoi da «Guida».');
        }
        $slide = max(1, min(count(self::SLIDES), (int) ($_GET['p'] ?? 1)));
        return $this->view('welcome', [
            'slide' => $slide,
            'slides' => self::SLIDES,
            'edition' => Edition::current() ?? '',
            'info' => Edition::info(),
            'modules' => Edition::modules(),
            'siteUrl' => rtrim(url('/'), '/'),
        ], 'Guida · ' . self::SLIDES[$slide - 1]);
    }
}
