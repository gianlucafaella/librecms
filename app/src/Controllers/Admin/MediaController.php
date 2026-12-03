<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\MediaStore;
use GF\Core\Response;

final class MediaController extends Base
{
    public function index(): Response
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (($_POST['action'] ?? '') === 'optimize') {
                if (!Auth::isAdmin()) {
                    return $this->forbidden();
                }
                $r = MediaStore::optimizeExisting();
                Audit::log('media.optimize', "{$r['converted']} file");
                return $this->back('/admin/media', $r['error'] ?? "Convertite in WebP {$r['converted']} immagini, risparmiati " . round($r['saved'] / 1024) . ' KB.');
            }
            $files = $_FILES['files'] ?? null;
            $ok = 0;
            $errors = [];
            if (is_array($files) && is_array($files['name'] ?? null)) {
                foreach ($files['name'] as $i => $name) {
                    [$id, $err] = MediaStore::store((string) $files['tmp_name'][$i], (string) $name, (int) $files['error'][$i]);
                    $err ? $errors[] = $name . ': ' . $err : $ok++;
                }
            }
            if ($ok) {
                Audit::log('media.upload', "$ok file");
            }
            return $this->back('/admin/media', "Caricati $ok file." . ($errors ? ' Errori: ' . implode('; ', $errors) : ''), $errors ? 'error' : 'ok');
        }
        $q = trim((string) ($_GET['q'] ?? ''));
        $rows = DB::all('SELECT * FROM gf_media' . ($q !== '' ? ' WHERE path LIKE ? OR alt LIKE ? OR title LIKE ?' : '') . ' ORDER BY id DESC', $q !== '' ? array_fill(0, 3, "%$q%") : []);
        return $this->view('media', ['rows' => $rows, 'q' => $q, 'maxUpload' => ini_get('upload_max_filesize')], 'Media');
    }

    public function update(int $id): Response
    {
        DB::run('UPDATE gf_media SET alt = ?, title = ? WHERE id = ?', [mb_substr($this->in('alt'), 0, 255), mb_substr($this->in('title'), 0, 255), $id]);
        Cache::contentChanged();
        return $this->back('/admin/media#m' . $id, 'Testo alternativo salvato.');
    }

    public function delete(int $id): Response
    {
        $m = DB::one('SELECT * FROM gf_media WHERE id = ?', [$id]);
        if (!$m) {
            return (new DashboardController())->notFound();
        }
        $used = (int) DB::value('SELECT COUNT(*) FROM gf_entries WHERE body LIKE ?', ['%/media/' . $m['path'] . '%'])
            + (int) DB::value('SELECT COUNT(*) FROM gf_pages WHERE body LIKE ? OR data LIKE ?', ['%' . $m['path'] . '%', '%' . $m['path'] . '%']);
        if ($used && empty($_POST['force'])) {
            return $this->back('/admin/media#m' . $id, "Il file è usato in $used contenuti: rimuovilo prima dai testi.", 'error');
        }
        $abs = realpath(MediaStore::dir() . '/' . $m['path']);
        if ($abs && str_starts_with($abs, realpath(MediaStore::dir()))) {
            @unlink($abs);
        }
        DB::run('DELETE FROM gf_media WHERE id = ?', [$id]);
        Cache::contentChanged();
        Audit::log('media.delete', $m['path']);
        return $this->back('/admin/media', 'File eliminato.');
    }
}
