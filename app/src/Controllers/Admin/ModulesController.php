<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\Edition;
use GF\Core\Migrator;
use GF\Core\Response;
use GF\Install\Starter;

/**
 * LibreCMS: attivazione dei moduli compatibili con la configurazione (solo amministratori).
 * Spegnere un modulo non cancella nulla: tabelle e contenuti restano, il sito smette di esporli.
 * Accenderlo applica le sue migrazioni (se mancano).
 */
final class ModulesController extends Base
{
    public const INFO = [
        'podcast' => ['Podcast', 'Episodi con audio, serie, feed RSS per le app di podcast.'],
        'music' => ['Musica', 'Brani con audio e artisti, catalogo e pagine degli artisti.'],
        'menu' => ['Menu', 'Menu principale modificabile dal pannello.'],
        'homesections' => ['Categorie e homepage a sezioni', 'Categorie con sottocategorie, archivi per categoria e tag, sezioni della homepage.'],
        'authors' => ['Autori', 'Profili autore, firma dei contenuti, ruolo Autore con revisione.'],
        'footnotes' => ['Note e bibliografia', 'Note a piè di pagina e bibliografia nello stile Chicago.'],
        'embeds' => ['Video e audio incorporati', 'YouTube, Vimeo, Spotify, SoundCloud caricati solo dopo il clic del visitatore; file video e audio.'],
        'pdf' => ['PDF', 'Scaricamento dei contenuti in PDF impaginato.'],
        'copyprotect' => ['Protezione dalla copia', 'Scoraggia la copia del testo degli articoli.'],
        'stripe' => ['Donazioni (Stripe)', 'Donazioni singole e mensili con Stripe Checkout.'],
        'collaborations' => ['Collaborazioni', 'Modulo pubblico per proporre una collaborazione, con gestione delle richieste.'],
        'supporters' => ['Sostenitori', 'Pagine dei sostenitori e dei donatori.'],
        'shop' => ['Negozio', 'Catalogo prodotti con varianti, magazzino, prodotti digitali, categorie e filtri.'],
    ];

    public function index(): Response
    {
        if (!Auth::isAdmin() || !Edition::configurable()) {
            return $this->forbidden();
        }
        $edition = Edition::current() ?? '';
        $info = Edition::info($edition);
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['area'])) {
            return $this->addArea((string) $_POST['area']);
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $before = Edition::modules();
            $wanted = array_values(array_filter((array) ($_POST['modules'] ?? []), 'is_string'));
            Edition::save($edition, $wanted);
            $applied = (new Migrator(DB::pdo()))->migrate();
            \GF\Services\LegalPages::generate();
            Cache::contentChanged();
            $on = array_diff(Edition::modules(), $before);
            $off = array_diff($before, Edition::modules());
            Audit::log('modules.update', 'attivati: ' . (implode(', ', $on) ?: '—') . '; disattivati: ' . (implode(', ', $off) ?: '—') . ($applied ? '; migrazioni: ' . implode(', ', $applied) : ''));
            return $this->back('/admin/moduli', 'Moduli aggiornati.' . ($off ? ' I contenuti dei moduli disattivati restano salvati.' : ''));
        }
        return $this->view('modules', [
            'edition' => $info['label'] ?? $edition,
            'areas' => Edition::areas(),
            'available' => Edition::compatible(),
            'active' => Edition::modules(),
            'info' => self::INFO,
        ], 'Moduli');
    }

    /** Attiva un'area non scelta all'installazione: moduli predefiniti, migrazioni, pagine e voci di menu mancanti. */
    private function addArea(string $area): Response
    {
        try {
            Edition::addArea($area);
        } catch (\InvalidArgumentException) {
            return $this->back('/admin/moduli', 'Area non valida o già attiva.', 'error');
        }
        $applied = (new Migrator(DB::pdo()))->migrate();
        $created = Starter::area($area);
        \GF\Services\LegalPages::generate();
        Cache::contentChanged();
        Audit::log('areas.add', $area . '; pagine create: ' . (implode(', ', $created) ?: '—') . ($applied ? '; migrazioni: ' . implode(', ', $applied) : ''));
        return $this->back('/admin/moduli', 'Area «' . SITE['editions'][$area]['label'] . '» attivata. Contenuti, pagine e menu esistenti non sono stati modificati'
            . ($created ? '; pagine aggiunte: ' . implode(', ', $created) . '.' : '.'));
    }
}
