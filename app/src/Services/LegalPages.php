<?php
declare(strict_types=1);

namespace GF\Services;

use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\Edition;
use GF\Repositories\Settings;

/**
 * Privacy e cookie policy generate dai dati del titolare (Impostazioni) e dai moduli attivi.
 * Solo profili configurabili (LibreCMS). Con «legal_auto» spento le pagine non vengono più toccate.
 */
final class LegalPages
{
    public const FIELDS = ['legal_owner' => 'Titolare del trattamento (nome o ragione sociale)', 'legal_address' => 'Indirizzo del titolare', 'legal_email' => 'Email per la privacy'];

    public static function enabled(): bool
    {
        return Edition::configurable() && Settings::get('legal_auto', '1') === '1';
    }

    public static function generate(): void
    {
        if (!self::enabled()) {
            return;
        }
        $owner = Settings::get('legal_owner');
        $email = Settings::get('legal_email') ?: Settings::get('email');
        $ready = $owner !== '' && $email !== '';
        self::put('privacy-policy', self::privacy($owner, Settings::get('legal_address'), $email), $ready ? 'published' : 'draft');
        self::put('cookie-policy', self::cookies(), 'published');
        Cache::contentChanged();
    }

    private static function put(string $slug, string $body, string $status): void
    {
        DB::run('UPDATE gf_pages SET body = ?, status = ?, updated_at = NOW() WHERE slug = ?', [$body, $status, $slug]);
    }

    private static function privacy(string $owner, string $address, string $email): string
    {
        $h = fn (string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $who = $owner !== '' ? $h($owner) . ($address !== '' ? ', ' . $h($address) : '') : '<em>da indicare in Impostazioni</em>';
        $mail = $email !== '' ? '<a href="mailto:' . $h($email) . '">' . $h($email) . '</a>' : '<em>da indicare in Impostazioni</em>';
        $it = ["<h2>Titolare del trattamento</h2><p>$who. Contatto: $mail.</p>",
            '<h2>Nessuna profilazione</h2><p>Questo sito non effettua profilazione, non usa cookie di profilazione né strumenti di statistica o pubblicità di terze parti e non vende né cede dati personali.</p>',
            '<h2>Dati raccolti</h2><ul><li><strong>Dati di navigazione</strong>: il server registra, come ogni sito web, indirizzo IP, data e pagina richiesta, per sicurezza e funzionamento (legittimo interesse, art. 6.1.f GDPR). Sono conservati per il tempo previsto dal fornitore di hosting.</li>'];
        $en = ["<h2>Data controller</h2><p>$who. Contact: $mail.</p>",
            '<h2>No profiling</h2><p>This website does not profile visitors, uses no profiling cookies, third-party analytics or advertising tools, and does not sell or share personal data.</p>',
            '<h2>Data collected</h2><ul><li><strong>Browsing data</strong>: like every website, the server logs IP address, date and requested page for security and operation (legitimate interest, Art. 6(1)(f) GDPR), kept as long as the hosting provider requires.</li>'];
        if ($email !== '') {
            $it[] = '<li><strong>Email</strong>: se ci scrivi, usiamo il tuo indirizzo e il messaggio solo per risponderti.</li>';
            $en[] = '<li><strong>Email</strong>: if you write to us, your address and message are used only to reply.</li>';
        }
        if (module('collaborations')) {
            $it[] = '<li><strong>Modulo di collaborazione</strong>: nome, email e testo della proposta, usati solo per valutarla e risponderti; cancellati su richiesta.</li>';
            $en[] = '<li><strong>Collaboration form</strong>: name, email and proposal text, used only to evaluate it and reply; deleted on request.</li>';
        }
        if (module('stripe')) {
            $it[] = '<li><strong>Donazioni</strong>: il pagamento è gestito da Stripe, che tratta i dati della carta come titolare autonomo; il sito riceve solo importo, nome ed email.</li>';
            $en[] = '<li><strong>Donations</strong>: payments are handled by Stripe as an independent controller; the site only receives amount, name and email.</li>';
        }
        $it[] = '</ul><h2>I tuoi diritti</h2><p>Puoi chiedere accesso, rettifica, cancellazione, limitazione, portabilità o opporti al trattamento scrivendo al contatto qui sopra, e proporre reclamo al Garante per la protezione dei dati personali.</p>';
        $en[] = '</ul><h2>Your rights</h2><p>You can request access, rectification, erasure, restriction, portability or object to processing by writing to the contact above, and lodge a complaint with your data protection authority.</p>';
        return implode('', $it) . '<hr><h2>English version</h2>' . implode('', $en);
    }

    private static function cookies(): string
    {
        $session = htmlspecialchars((string) (SITE['session'] ?? 'session'), ENT_QUOTES, 'UTF-8');
        $audio = module('podcast') || module('music');
        $it = '<p>Questo sito usa solo <strong>cookie tecnici</strong> e <strong>non effettua profilazione</strong>: niente cookie di profilazione, statistica o pubblicità, né strumenti di tracciamento di terze parti. Per questo non serve un banner di consenso.</p>'
            . "<table><thead><tr><th>Nome</th><th>Scopo</th><th>Durata</th></tr></thead><tbody><tr><td><code>$session</code></td><td>Sessione dell’area riservata, impostato solo a chi accede al pannello</td><td>Fino alla chiusura del browser</td></tr></tbody></table>"
            . '<p>Nel browser del visitatore (localStorage, mai inviato al server) restano il tema chiaro o scuro' . ($audio ? ' e la coda di ascolto' : '') . '.</p>'
            . (module('embeds') ? '<p>I contenuti esterni (video, audio di altri servizi) vengono caricati solo dopo un clic del visitatore: prima del clic nessun dato va a terzi.</p>' : '');
        $en = '<p>This website uses <strong>technical cookies only</strong> and <strong>does no profiling</strong>: no profiling, analytics or advertising cookies and no third-party trackers, so no consent banner is needed.</p>'
            . "<table><thead><tr><th>Name</th><th>Purpose</th><th>Duration</th></tr></thead><tbody><tr><td><code>$session</code></td><td>Admin area session, set only for those who sign in</td><td>Until the browser is closed</td></tr></tbody></table>"
            . '<p>The visitor’s browser keeps (localStorage, never sent to the server) the light or dark theme' . ($audio ? ' and the listening queue' : '') . '.</p>'
            . (module('embeds') ? '<p>External content (videos, audio from other services) loads only after the visitor clicks: nothing is sent to third parties before that.</p>' : '');
        return $it . '<hr><h2>English version</h2>' . $en;
    }
}
