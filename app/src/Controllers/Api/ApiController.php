<?php
declare(strict_types=1);

namespace GF\Controllers\Api;

use GF\Admin\StructuredForm;
use GF\Core\Audit;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\MediaStore;
use GF\Core\RateLimiter;
use GF\Core\Response;
use GF\Core\Router;
use GF\Repositories\Content;
use GF\Services\ApiTokens;
use GF\Services\EntryService;
use GF\Services\PageService;

/**
 * API contenuti /api/v1 (JSON) per Claude Code e script: autenticazione con token personale Bearer.
 * Agisce solo sui contenuti: nessun accesso a codice, impostazioni, utenti o sicurezza.
 */
final class ApiController
{
    private const ENTRY_KEYS = ['title', 'slug', 'excerpt', 'body', 'cover_media_id', 'status', 'published_at', 'featured', 'sort', 'seo_title', 'seo_description', 'canonical', 'noindex', 'data', 'tags'];
    private const PAGE_KEYS = ['title', 'slug', 'body', 'status', 'in_menu', 'sort', 'seo_title', 'seo_description', 'canonical', 'noindex', 'data'];
    private const MAX_BODY = 2 * 1024 * 1024;

    private array $auth = [];

    public function handle(string $method, string $path): Response
    {
        $r = $this->route($method, $path);
        $r->headers['Cache-Control'] = 'no-store';
        $r->headers['X-Robots-Tag'] = 'noindex, nofollow';
        return $r;
    }

    private function route(string $method, string $path): Response
    {
        // Eccezione all'obbligo HTTPS solo per il server di sviluppo di PHP (su hosting un proxy locale ha REMOTE_ADDR 127.0.0.1).
        $loopback = PHP_SAPI === 'cli-server' && in_array(client_ip(), ['127.0.0.1', '::1'], true);
        if (!is_https() && !$loopback) {
            return self::error(403, 'https_required', 'L’API è disponibile solo via HTTPS.');
        }
        $fail = new RateLimiter(20, 900);
        $ipKey = 'api-fail|' . client_ip();
        if ($fail->tooMany($ipKey)) {
            return self::error(429, 'too_many_attempts', 'Troppi tentativi non autorizzati. Riprova tra 15 minuti.');
        }
        $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        $auth = preg_match('/^Bearer\s+(\S+)$/i', $header, $m) ? ApiTokens::find($m[1]) : null;
        if (!$auth) {
            $fail->hit($ipKey);
            return self::error(401, 'unauthorized', 'Token mancante, non valido, scaduto o revocato.') ;
        }
        if (!(new RateLimiter(600, 600))->hit('api|' . $auth['token_id'])) {
            return self::error(429, 'rate_limited', 'Limite di 600 richieste ogni 10 minuti superato.');
        }
        if ($auth['role'] === 'author') {
            // Gli autori passano dal flusso di revisione del pannello: l'API è riservata a editor e amministratori.
            return self::error(403, 'forbidden_role', 'Il ruolo Autore non può usare l’API.');
        }
        $this->auth = $auth;

        $r = new Router();
        $r->get('/api/v1', fn () => $this->me());
        $r->get('/api/v1/entries', fn () => $this->listEntries());
        $r->post('/api/v1/entries', fn () => $this->createEntry());
        $r->get('/api/v1/entries/{id}', fn ($p) => $this->getEntry((int) $p['id']));
        $r->patch('/api/v1/entries/{id}', fn ($p) => $this->updateEntry((int) $p['id']));
        $r->delete('/api/v1/entries/{id}', fn ($p) => $this->deleteEntry((int) $p['id']));
        $r->get('/api/v1/entries/{id}/revisions', fn ($p) => $this->revisions((int) $p['id']));
        $r->post('/api/v1/entries/{id}/revisions/{rev}/restore', fn ($p) => $this->restore((int) $p['id'], (int) $p['rev']));
        $r->get('/api/v1/pages', fn () => $this->listPages());
        $r->get('/api/v1/pages/{id}', fn ($p) => $this->getPage($p['id']));
        $r->patch('/api/v1/pages/{id}', fn ($p) => $this->updatePage($p['id']));
        $r->get('/api/v1/media', fn () => $this->listMedia());
        $r->post('/api/v1/media', fn () => $this->upload());
        $r->patch('/api/v1/media/{id}', fn ($p) => $this->updateMedia((int) $p['id']));

        $match = $r->match($method, $path);
        if ($match === false) {
            return self::error(405, 'method_not_allowed', 'Metodo non consentito per questa risorsa.');
        }
        if ($match === null) {
            return self::error(404, 'not_found', 'Endpoint inesistente. Vedi docs/API.md.');
        }
        return $match[0]($match[1]);
    }

    // --- Risposte ---

    public static function json(mixed $data, int $status = 200): Response
    {
        return new Response(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n", $status, ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public static function error(int $status, string $code, string $message, array $details = []): Response
    {
        return self::json(['error' => ['code' => $code, 'message' => $message] + ($details ? ['details' => $details] : [])], $status);
    }

    private function can(string $scope): ?Response
    {
        return in_array($scope, $this->auth['scopes'], true) ? null : self::error(403, 'insufficient_scope', "Il token non ha il permesso $scope.");
    }

    private function via(): string
    {
        return ' (API: ' . $this->auth['token_name'] . ')';
    }

    /** Corpo JSON della richiesta, limitato alle chiavi ammesse. */
    private function body(array $allowed): array|Response
    {
        $raw = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if (strlen($raw) > self::MAX_BODY) {
            return self::error(413, 'too_large', 'Corpo della richiesta oltre 2 MB.');
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            return self::error(400, 'invalid_json', 'Il corpo deve essere un oggetto JSON.');
        }
        if ($unknown = array_diff(array_keys($data), $allowed)) {
            return self::error(422, 'unknown_fields', 'Campi non ammessi: ' . implode(', ', $unknown), ['allowed' => $allowed]);
        }
        return $data;
    }

    // --- Info ---

    private function me(): Response
    {
        return self::json([
            'user' => ['id' => (int) $this->auth['id'], 'name' => $this->auth['display_name'], 'role' => $this->auth['role']],
            'token' => ['name' => $this->auth['token_name'], 'scopes' => $this->auth['scopes'], 'expires_at' => $this->auth['expires_at']],
            'types' => array_map(fn ($t) => $t['label'], Content::types()),
            'site' => rtrim(url('/'), '/'),
        ]);
    }

    // --- Contenuti ---

    private function entryOut(array $e, bool $full = true): array
    {
        $now = time();
        $out = [
            'id' => (int) $e['id'],
            'type' => $e['type'],
            'title' => $e['title'],
            'slug' => $e['slug'],
            'status' => $e['status'],
            'live' => $e['status'] === 'published' && strtotime($e['published_at']) <= $now,
            'published_at' => $e['published_at'],
            'updated_at' => $e['updated_at'],
            'url' => url(Content::entryUrl($e)),
            'preview_url' => url('/admin/anteprima/' . $e['type'] . '/' . $e['id']),
            'excerpt' => $e['excerpt'],
            'featured' => (bool) $e['featured'],
            'sort' => (int) $e['sort'],
            'cover_media_id' => $e['cover_media_id'] !== null ? (int) $e['cover_media_id'] : null,
        ];
        if ($full) {
            $out += [
                'body' => $e['body'],
                'seo_title' => $e['seo_title'],
                'seo_description' => $e['seo_description'],
                'canonical' => $e['canonical'],
                'noindex' => (bool) $e['noindex'],
                'data' => (object) json_data($e['data']),
                'tags' => EntryService::tags((int) $e['id']),
            ];
        }
        return $out;
    }

    private function listEntries(): Response
    {
        $where = ['1 = 1'];
        $params = [];
        if (($type = (string) ($_GET['type'] ?? '')) !== '') {
            if (!isset(Content::types()[$type])) {
                return self::error(422, 'invalid_type', 'Tipo non valido.', ['allowed' => array_keys(Content::types())]);
            }
            $where[] = 'type = ?';
            $params[] = $type;
        }
        $status = (string) ($_GET['status'] ?? '');
        $where[] = match ($status) {
            'draft' => "status = 'draft'",
            'published' => "status = 'published' AND published_at <= NOW()",
            'scheduled' => "status = 'published' AND published_at > NOW()",
            default => '1 = 1',
        };
        if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') {
            $where[] = '(title LIKE ? OR body LIKE ?)';
            array_push($params, "%$q%", "%$q%");
        }
        $limit = min(100, max(1, (int) ($_GET['limit'] ?? 50)));
        $offset = max(0, (int) ($_GET['offset'] ?? 0));
        $sql = ' FROM gf_entries WHERE ' . implode(' AND ', $where);
        $rows = DB::all('SELECT *' . $sql . " ORDER BY published_at DESC LIMIT $limit OFFSET $offset", $params);
        return self::json([
            'data' => array_map(fn ($e) => $this->entryOut($e, false), $rows),
            'total' => (int) DB::value('SELECT COUNT(*)' . $sql, $params),
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }

    private function findEntry(int $id): ?array
    {
        return DB::one('SELECT * FROM gf_entries WHERE id = ?', [$id]);
    }

    private function getEntry(int $id): Response
    {
        $e = $this->findEntry($id);
        return $e ? self::json($this->entryOut($e)) : self::error(404, 'not_found', 'Contenuto inesistente.');
    }

    /** Converte un contenuto del DB nel formato di input della validazione (per gli aggiornamenti parziali). */
    private static function entryInput(array $e): array
    {
        return array_intersect_key($e, array_flip(EntryService::FIELDS)) + ['data' => []];
    }

    private function saveEntry(string $type, array $entry, array $body, int $status): Response
    {
        $in = array_replace(self::entryInput($entry), ['data' => json_data((string) $entry['data'])], $body);
        if (isset($body['data']) && !is_array($body['data'])) {
            return self::error(422, 'validation', 'Il campo data deve essere un oggetto.');
        }
        if (isset($body['data'])) {
            $in['data'] = array_replace(json_data((string) $entry['data']), $body['data']);
        }
        [$row, $errors] = EntryService::validate($type, $in, $entry);
        if ($errors) {
            return self::error(422, 'validation', 'Dati non validi.', $errors);
        }
        $tags = null;
        if (array_key_exists('tags', $body)) {
            $tags = is_array($body['tags']) ? implode(',', array_filter($body['tags'], 'is_string')) : (string) $body['tags'];
        }
        $id = EntryService::save($type, $entry, $row, $tags, (int) $this->auth['id'], $this->via());
        return self::json($this->entryOut($this->findEntry($id)), $status);
    }

    private function createEntry(): Response
    {
        if ($r = $this->can('content:write')) {
            return $r;
        }
        $body = $this->body([...self::ENTRY_KEYS, 'type']);
        if ($body instanceof Response) {
            return $body;
        }
        $type = (string) ($body['type'] ?? '');
        if (!isset(Content::types()[$type])) {
            return self::error(422, 'invalid_type', 'Specifica "type".', ['allowed' => array_keys(Content::types())]);
        }
        unset($body['type']);
        return $this->saveEntry($type, EntryService::blank($type), $body, 201);
    }

    private function updateEntry(int $id): Response
    {
        if ($r = $this->can('content:write')) {
            return $r;
        }
        $e = $this->findEntry($id);
        if (!$e) {
            return self::error(404, 'not_found', 'Contenuto inesistente.');
        }
        $body = $this->body(self::ENTRY_KEYS);
        return $body instanceof Response ? $body : $this->saveEntry($e['type'], $e, $body, 200);
    }

    private function deleteEntry(int $id): Response
    {
        if ($r = $this->can('content:write')) {
            return $r;
        }
        $e = $this->findEntry($id);
        if (!$e) {
            return self::error(404, 'not_found', 'Contenuto inesistente.');
        }
        EntryService::delete($e['type'], $e, (int) $this->auth['id'], $this->via());
        return self::json(['deleted' => $id]);
    }

    private function revisions(int $id): Response
    {
        if (!$this->findEntry($id)) {
            return self::error(404, 'not_found', 'Contenuto inesistente.');
        }
        $rows = DB::all("SELECT r.id, r.created_at, r.data, u.display_name FROM gf_revisions r LEFT JOIN gf_users u ON u.id = r.user_id WHERE r.entity = 'entry' AND r.entity_id = ? ORDER BY r.id DESC LIMIT 50", [$id]);
        return self::json(['data' => array_map(fn ($r) => ['id' => (int) $r['id'], 'created_at' => $r['created_at'], 'user' => $r['display_name'], 'title' => json_data($r['data'])['title'] ?? null], $rows)]);
    }

    private function restore(int $id, int $revId): Response
    {
        if ($r = $this->can('content:write')) {
            return $r;
        }
        $e = $this->findEntry($id);
        $rev = DB::one("SELECT * FROM gf_revisions WHERE id = ? AND entity = 'entry' AND entity_id = ?", [$revId, $id]);
        if (!$e || !$rev) {
            return self::error(404, 'not_found', 'Contenuto o revisione inesistente.');
        }
        EntryService::restore($e['type'], $e, $rev, (int) $this->auth['id'], $this->via());
        return self::json($this->entryOut($this->findEntry($id)));
    }

    // --- Pagine ---

    private function pageOut(array $p, bool $full = true): array
    {
        $out = [
            'id' => (int) $p['id'], 'slug' => $p['slug'], 'title' => $p['title'], 'template' => $p['template'], 'status' => $p['status'],
            'in_menu' => (bool) $p['in_menu'], 'sort' => (int) $p['sort'], 'updated_at' => $p['updated_at'],
            'system' => in_array($p['slug'], PageService::SYSTEM, true),
            'url' => url($p['slug'] === 'home' ? '/' : '/' . $p['slug'] . '/'),
            'preview_url' => url('/admin/pagine/' . $p['id'] . '/anteprima'),
        ];
        if ($full) {
            $out += ['body' => $p['body'], 'data' => (object) json_data($p['data']), 'seo_title' => $p['seo_title'], 'seo_description' => $p['seo_description'], 'canonical' => $p['canonical'], 'noindex' => (bool) $p['noindex']];
        }
        return $out;
    }

    private function findPage(string $idOrSlug): ?array
    {
        return ctype_digit($idOrSlug)
            ? DB::one('SELECT * FROM gf_pages WHERE id = ?', [(int) $idOrSlug])
            : DB::one('SELECT * FROM gf_pages WHERE slug = ?', [$idOrSlug]);
    }

    private function listPages(): Response
    {
        return self::json(['data' => array_map(fn ($p) => $this->pageOut($p, false), DB::all('SELECT * FROM gf_pages ORDER BY sort, title'))]);
    }

    private function getPage(string $idOrSlug): Response
    {
        $p = $this->findPage($idOrSlug);
        return $p ? self::json($this->pageOut($p)) : self::error(404, 'not_found', 'Pagina inesistente.');
    }

    private function updatePage(string $idOrSlug): Response
    {
        if ($r = $this->can('content:write')) {
            return $r;
        }
        $page = $this->findPage($idOrSlug);
        if (!$page) {
            return self::error(404, 'not_found', 'Pagina inesistente.');
        }
        $body = $this->body(self::PAGE_KEYS);
        if ($body instanceof Response) {
            return $body;
        }
        if (isset($body['data']) && !is_array($body['data'])) {
            return self::error(422, 'validation', 'Il campo data deve essere un oggetto.');
        }
        $current = json_data($page['data']);
        if (isset($body['data']) && ($unknown = array_diff(array_keys($body['data']), array_keys($current)))) {
            return self::error(422, 'unknown_fields', 'Chiavi di data non presenti nella struttura della pagina: ' . implode(', ', $unknown), ['allowed' => array_keys($current)]);
        }
        $in = array_replace(
            array_intersect_key($page, array_flip(self::PAGE_KEYS)),
            $body,
            ['data' => isset($body['data']) ? StructuredForm::fromJson($body['data'], $current) : $current],
        );
        if (!array_key_exists('body', $body)) {
            unset($in['body']);
        }
        [$row, $errors] = PageService::validate($page, $in);
        if ($errors) {
            return self::error(422, 'validation', 'Dati non validi.', $errors);
        }
        PageService::save($page, $row, (int) $this->auth['id'], $this->via());
        return self::json($this->pageOut($this->findPage((string) $page['id'])));
    }

    // --- Media ---

    private static function mediaOut(array $m): array
    {
        return ['id' => (int) $m['id'], 'url' => url('/media/' . $m['path']), 'path' => '/media/' . $m['path'], 'mime' => $m['mime'], 'size' => (int) $m['size'],
            'width' => $m['width'] !== null ? (int) $m['width'] : null, 'height' => $m['height'] !== null ? (int) $m['height'] : null, 'alt' => $m['alt'], 'title' => $m['title']];
    }

    private function listMedia(): Response
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $rows = DB::all('SELECT * FROM gf_media' . ($q !== '' ? ' WHERE path LIKE ? OR alt LIKE ? OR title LIKE ?' : '') . ' ORDER BY id DESC', $q !== '' ? array_fill(0, 3, "%$q%") : []);
        return self::json(['data' => array_map([self::class, 'mediaOut'], $rows)]);
    }

    private function upload(): Response
    {
        if ($r = $this->can('media:write')) {
            return $r;
        }
        $f = $_FILES['file'] ?? null;
        if (!is_array($f) || is_array($f['name'] ?? null)) {
            return self::error(400, 'missing_file', 'Invia un file nel campo multipart "file".');
        }
        [$id, $err] = MediaStore::store((string) $f['tmp_name'], (string) $f['name'], (int) $f['error']);
        if ($err) {
            return self::error(422, 'upload_rejected', $err);
        }
        DB::run('UPDATE gf_media SET alt = ?, title = ? WHERE id = ?', [mb_substr(strip_tags((string) ($_POST['alt'] ?? '')), 0, 255), mb_substr(strip_tags((string) ($_POST['title'] ?? '')), 0, 255), $id]);
        Audit::log('media.upload', '1 file' . $this->via(), (int) $this->auth['id']);
        return self::json(self::mediaOut(DB::one('SELECT * FROM gf_media WHERE id = ?', [$id])), 201);
    }

    private function updateMedia(int $id): Response
    {
        if ($r = $this->can('media:write')) {
            return $r;
        }
        $m = DB::one('SELECT * FROM gf_media WHERE id = ?', [$id]);
        if (!$m) {
            return self::error(404, 'not_found', 'Media inesistente.');
        }
        $body = $this->body(['alt', 'title']);
        if ($body instanceof Response) {
            return $body;
        }
        DB::run('UPDATE gf_media SET alt = ?, title = ? WHERE id = ?', [
            mb_substr(strip_tags((string) ($body['alt'] ?? $m['alt'])), 0, 255),
            mb_substr(strip_tags((string) ($body['title'] ?? $m['title'])), 0, 255),
            $id,
        ]);
        Cache::contentChanged();
        return self::json(self::mediaOut(DB::one('SELECT * FROM gf_media WHERE id = ?', [$id])));
    }
}
