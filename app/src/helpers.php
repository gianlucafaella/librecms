<?php
declare(strict_types=1);

use GF\Core\Config;

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Modulo attivo per questo sito (elenco in sites/<id>/site.php → 'modules', o scelto dal pannello con SITE['editions']). */
function module(string $name): bool
{
    return in_array($name, GF\Core\Edition::modules(), true);
}

/** URL assoluto del sito per un percorso interno. */
function url(string $path = '/'): string
{
    return rtrim((string) Config::get('app.url', ''), '/') . '/' . ltrim($path, '/');
}

/** Asset con cache-busting basato su mtime. */
function asset(string $path): string
{
    $file = PUBLIC_PATH . '/assets/' . ltrim($path, '/');
    if (SITE_OVERLAY && is_file(SITE_OVERLAY . '/public/assets/' . ltrim($path, '/'))) {
        $file = SITE_OVERLAY . '/public/assets/' . ltrim($path, '/');
    }
    $v = is_file($file) ? substr(md5((string) filemtime($file)), 0, 8) : GF_VERSION;
    return '/assets/' . ltrim($path, '/') . '?v=' . $v;
}

/**
 * URL sicuro per href/src: ammessi solo http(s), mailto, tel e URL relativi; altrimenti stringa vuota.
 * Il controllo ignora spazi e caratteri di controllo che i browser scartano (es. "java\tscript:").
 */
function safe_url(?string $url): string
{
    $url = trim((string) $url);
    $probe = preg_replace('/[\x00-\x20]+/', '', $url);
    if (preg_match('#^[^/?\#]*:#', $probe) && !preg_match('#^(https?|mailto|tel):#i', $probe)) {
        return '';
    }
    return $url;
}

/** Percorso URL codificato per un header Location (niente "\" o caratteri di controllo interpretabili dal browser). */
function encode_path(string $path): string
{
    return implode('/', array_map('rawurlencode', explode('/', $path)));
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
        || (Config::get('app.trust_proxy', false) && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/** La richiesta proviene da una pagina del sito stesso (Origin, o in mancanza Referer)? Difesa CSRF per i form pubblici senza sessione. */
function same_origin_request(): bool
{
    $u = parse_url(url('/'));
    $site = ($u['scheme'] ?? '') . '://' . ($u['host'] ?? '') . (isset($u['port']) ? ':' . $u['port'] : '');
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    if ($origin !== '') {
        return $origin === $site;
    }
    $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    return $ref !== '' && str_starts_with($ref, $site . '/');
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function json_data(?string $json): array
{
    if ($json === null || $json === '') {
        return [];
    }
    $data = json_decode($json, true);
    return is_array($data) ? $data : [];
}

function format_date(?string $date): string
{
    if (!$date) {
        return '';
    }
    $months = ['gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre'];
    $ts = strtotime($date);
    return date('j', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts);
}

/** "Cliente - Ruolo" (convenzione dei titoli WordPress) → [cliente, ruolo]. */
function split_title(string $title): array
{
    $parts = preg_split('/\s+[-–]\s+/u', $title, 2);
    return [trim($parts[0]), trim($parts[1] ?? '')];
}

/** Variante cromatica stabile per le copertine generative (nessuno stile inline: CSP). */
function cover_variant(string $slug): int
{
    return crc32($slug) % 6 + 1;
}

function initials(string $text): string
{
    // Esclude le forme societarie (S.p.A., S.r.l.) dalle iniziali.
    $text = trim(preg_replace('/\b(s\.?p\.?a|s\.?r\.?l|s\.?n\.?c|s\.?a\.?s)\b\.?/iu', '', $text));
    preg_match_all('/\b(\p{Lu})/u', $text, $m);
    $s = implode('', array_slice($m[1], 0, 3));
    return $s !== '' ? $s : mb_strtoupper(mb_substr($text, 0, 2));
}

function reading_time(string $html): int
{
    return max(1, (int) round(str_word_count(strip_tags($html)) / 200));
}

function excerpt(string $html, int $len = 160): string
{
    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8')));
    return mb_strlen($text) > $len ? rtrim(mb_substr($text, 0, $len - 1)) . '…' : $text;
}
