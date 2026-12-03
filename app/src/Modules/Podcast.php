<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Repositories\Content;
use GF\Repositories\Settings;

/**
 * Modulo podcast: dati dell'episodio (audio, durata, numero, stagione) in entries.data
 * e feed RSS con estensioni iTunes in /podcast/feed.xml.
 */
final class Podcast
{
    private const MIME = ['mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'mp4' => 'audio/mp4', 'ogg' => 'audio/ogg'];

    /** @return array{0: array, 1: string[]} [dati, errori] */
    public static function fromInput(array $raw): array
    {
        $data = [];
        $errors = [];
        $s = fn (string $k) => is_scalar($raw[$k] ?? null) ? trim(strip_tags((string) $raw[$k])) : '';
        $audio = $s('audio');
        if ($audio !== '') {
            if (self::mime($audio) === null || !preg_match('#^(/media/uploads/[A-Za-z0-9/_.-]+|https://[^\s"<>]+)$#', $audio) || str_contains($audio, '..')) {
                $errors[] = 'Audio dell’episodio: indica un file .mp3/.m4a/.ogg della libreria Media o un URL https.';
            } else {
                $data['audio'] = $audio;
            }
        }
        $d = $s('duration');
        if ($d !== '') {
            if (preg_match('/^(?:(\d{1,2}):)?([0-5]?\d):([0-5]\d)$/', $d)) {
                $data['duration'] = $d;
            } else {
                $errors[] = 'Durata: usa il formato hh:mm:ss o mm:ss.';
            }
        }
        foreach (['episode', 'season'] as $k) {
            if (ctype_digit($s($k)) && (int) $s($k) > 0) {
                $data[$k] = (int) $s($k);
            }
        }
        if (!empty($raw['explicit'])) {
            $data['explicit'] = true;
        }
        return [$data, $errors];
    }

    public static function mime(string $url): ?string
    {
        return self::MIME[strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION))] ?? null;
    }

    /** Feed RSS 2.0 con estensioni iTunes (Apple Podcasts, Spotify e altre app lo accettano). */
    public static function feed(): string
    {
        $name = Settings::get('site_name');
        $desc = Settings::get('default_description');
        $base = Content::types()['podcast']['base'];
        $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:atom="http://www.w3.org/2005/Atom"><channel>'
            . '<title>' . e($name . ' — Podcast') . '</title><link>' . e(url("/$base/")) . '</link>'
            . '<atom:link href="' . e(url("/$base/feed.xml")) . '" rel="self" type="application/rss+xml"/>'
            . '<description>' . e($desc) . '</description><language>it-IT</language>'
            . '<itunes:author>' . e($name) . '</itunes:author><itunes:summary>' . e($desc) . '</itunes:summary>'
            . '<itunes:explicit>false</itunes:explicit><itunes:type>episodic</itunes:type>';
        if (is_file(PUBLIC_PATH . '/assets/img/podcast.jpg') || (defined('SITE_OVERLAY') && is_file(SITE_OVERLAY . '/public/assets/img/podcast.jpg'))) {
            $x .= '<itunes:image href="' . e(url('/assets/img/podcast.jpg')) . '"/>';
        }
        foreach (Content::entries('podcast', 100) as $en) {
            $d = json_data($en['data']);
            if (empty($d['audio'])) {
                continue; // senza audio non è un episodio pubblicabile nel feed
            }
            $link = url(Content::entryUrl($en));
            $audio = str_starts_with($d['audio'], '/') ? url($d['audio']) : $d['audio'];
            $size = str_starts_with($d['audio'], '/media/') ? (int) @filesize(PUBLIC_PATH . $d['audio']) : 0;
            $x .= '<item><title>' . e($en['title']) . '</title><link>' . e($link) . '</link><guid isPermaLink="true">' . e($link) . '</guid>'
                . '<pubDate>' . date(DATE_RSS, strtotime($en['published_at'])) . '</pubDate>'
                . '<description>' . e($en['excerpt'] ?: excerpt((string) $en['body'], 600)) . '</description>'
                . '<enclosure url="' . e($audio) . '" length="' . $size . '" type="' . e((string) self::mime($d['audio'])) . '"/>'
                . (isset($d['duration']) ? '<itunes:duration>' . e($d['duration']) . '</itunes:duration>' : '')
                . (isset($d['episode']) ? '<itunes:episode>' . (int) $d['episode'] . '</itunes:episode>' : '')
                . (isset($d['season']) ? '<itunes:season>' . (int) $d['season'] . '</itunes:season>' : '')
                . '<itunes:explicit>' . (!empty($d['explicit']) ? 'true' : 'false') . '</itunes:explicit>'
                . ($en['cover_path'] ? '<itunes:image href="' . e(url('/media/' . $en['cover_path'])) . '"/>' : '')
                . '</item>';
        }
        return $x . '</channel></rss>';
    }
}
