<?php
declare(strict_types=1);

namespace GF\Modules;

/**
 * Modulo embeds: video e audio nel corpo dei contenuti.
 *
 * Nel corpo un contenuto incorporato è <figure data-embed="provider:id"></figure> (inserito dall'editor da un URL).
 * Provider esterni (YouTube, Vimeo, Spotify, SoundCloud) sono mostrati con consenso "clicca per caricare":
 * nessuna richiesta a terzi finché il visitatore non sceglie di caricarli. I file caricati in /media/ diventano
 * lettori <video>/<audio> nativi.
 */
final class Embeds
{
    /** Domini che la CSP deve ammettere in frame-src quando il modulo è attivo. */
    public const FRAME_HOSTS = ['https://www.youtube-nocookie.com', 'https://player.vimeo.com', 'https://open.spotify.com', 'https://w.soundcloud.com'];
    public const AV = ['mp4' => 'video', 'webm' => 'video', 'mp3' => 'audio', 'm4a' => 'audio', 'ogg' => 'audio'];
    private const NAMES = ['youtube' => 'YouTube', 'vimeo' => 'Vimeo', 'spotify' => 'Spotify', 'soundcloud' => 'SoundCloud'];

    /** URL (o valore già normalizzato) → "provider:id", oppure null se non supportato. */
    public static function normalize(string $v): ?string
    {
        $v = trim(html_entity_decode($v, ENT_QUOTES));
        if (preg_match('#^(youtube|vimeo|spotify|soundcloud|file):(.+)$#', $v, $m)) {
            $v = match ($m[1]) {
                'youtube' => 'https://youtu.be/' . $m[2],
                'vimeo' => 'https://vimeo.com/' . $m[2],
                'spotify' => 'https://open.spotify.com/' . $m[2],
                'soundcloud' => 'https://soundcloud.com/' . $m[2],
                'file' => $m[2],
            };
        }
        if (preg_match('#^(?:https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtube-nocookie\.com/embed/|youtu\.be/))([A-Za-z0-9_-]{11})(?:[?&\#].*)?$#', $v, $m)) {
            return 'youtube:' . $m[1];
        }
        if (preg_match('#^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{5,12})(?:[/?\#].*)?$#', $v, $m)) {
            return 'vimeo:' . $m[1];
        }
        if (preg_match('#^https?://open\.spotify\.com/(?:embed/)?((?:episode|show|track|album|playlist)/[A-Za-z0-9]{10,32})(?:[?\#].*)?$#', $v, $m)) {
            return 'spotify:' . $m[1];
        }
        if (preg_match('#^https?://(?:www\.)?soundcloud\.com/([A-Za-z0-9_-]{1,100}/[A-Za-z0-9_-]{1,200}(?:/sets/[A-Za-z0-9_-]{1,200})?)/?(?:[?\#].*)?$#', $v, $m)) {
            return 'soundcloud:' . $m[1];
        }
        $path = preg_replace('#^https?://[^/]+#', '', $v); // URL assoluto del sito → percorso
        if (preg_match('#^/media/(uploads/[A-Za-z0-9/_.-]{1,200}\.(mp4|webm|mp3|m4a|ogg))$#i', $path, $m) && !str_contains($m[1], '..')) {
            return 'file:/media/' . $m[1];
        }
        return null;
    }

    /** Sostituisce i segnaposto con i blocchi di consenso o i lettori nativi. */
    public static function render(string $body): string
    {
        return (string) preg_replace_callback('#<figure data-embed="([^"]{1,300})"></figure>#', function ($m) {
            $n = self::normalize($m[1]);
            if ($n === null) {
                return '';
            }
            [$p, $id] = explode(':', $n, 2);
            if ($p === 'file') {
                $kind = self::AV[strtolower(pathinfo($id, PATHINFO_EXTENSION))];
                return '<figure class="embed embed-file"><' . $kind . ' controls preload="metadata" src="' . e($id) . '"></' . $kind . '></figure>';
            }
            [$src, $link] = match ($p) {
                'youtube' => ["https://www.youtube-nocookie.com/embed/$id", "https://www.youtube.com/watch?v=$id"],
                'vimeo' => ["https://player.vimeo.com/video/$id?dnt=1", "https://vimeo.com/$id"],
                'spotify' => ["https://open.spotify.com/embed/$id", "https://open.spotify.com/$id"],
                'soundcloud' => ['https://w.soundcloud.com/player/?url=' . rawurlencode("https://soundcloud.com/$id"), "https://soundcloud.com/$id"],
            };
            $audio = in_array($p, ['spotify', 'soundcloud'], true);
            $name = self::NAMES[$p];
            return '<figure class="embed embed-' . $p . ($audio ? ' is-audio' : '') . '" data-embed-src="' . e($src) . '" data-embed-title="' . e("Contenuto da $name") . '">'
                . '<div class="embed-consent"><p>Questo contenuto è ospitato da ' . $name . ', che al caricamento può raccogliere dati e impostare cookie.</p>'
                . '<p><button type="button" class="embed-load">Carica ' . ($audio ? 'l’audio' : 'il video') . '</button> '
                . '<a href="' . e($link) . '" rel="noopener" target="_blank">Apri su ' . $name . ' ↗</a></p></div></figure>';
        }, $body);
    }
}
