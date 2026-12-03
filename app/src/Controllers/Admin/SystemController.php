<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\Migrator;
use GF\Core\Response;
use GF\Update\Backup;
use GF\Update\Release;
use GF\Update\Updater;

/** /admin/sistema: aggiornamenti firmati, backup e ripristino, integrità dei file. Solo amministratori. */
final class SystemController extends Base
{
    private function guard(bool $reauth): ?Response
    {
        if (!Auth::isAdmin()) {
            return $this->forbidden();
        }
        return $reauth ? $this->needsReauth('/admin/sistema') : null;
    }

    public function index(): Response
    {
        if ($r = $this->guard(false)) {
            return $r;
        }
        return $this->view('system', [
            'version' => GF_VERSION,
            'integrity' => Release::integrity(),
            'hasKey' => Release::publicKey() !== null,
            'state' => Updater::state(),
            'backups' => Backup::list(),
            'maxUpload' => ini_get('upload_max_filesize'),
            'pending' => array_keys((new Migrator(DB::pdo()))->pending()),
        ], 'Sistema');
    }

    /** Migrazioni in sospeso dopo un aggiornamento manuale dei file (FTP, senza SSH): backup del database, poi migrazioni. */
    public function migrate(): Response
    {
        if ($r = $this->guard(true)) {
            return $r;
        }
        set_time_limit(300);
        $backup = basename(Backup::export(false, 'pre-migrazioni-' . GF_VERSION));
        try {
            $applied = (new Migrator(DB::pdo()))->migrate();
        } catch (\Throwable $e) {
            Audit::log('migrate.failed', $e->getMessage());
            return $this->back('/admin/sistema', 'Migrazione non riuscita: ' . $e->getMessage() . ". Il backup $backup permette di ripristinare il database.", 'error');
        }
        Cache::flush();
        Audit::log('migrate.done', implode(', ', $applied) . " (backup $backup)");
        return $this->back('/admin/sistema', $applied ? 'Migrazioni applicate: ' . implode(', ', $applied) . '.' : 'Nessuna migrazione in sospeso.');
    }

    /** Caricamento e applicazione di un pacchetto di aggiornamento. */
    public function update(): Response
    {
        if ($r = $this->guard(true)) {
            return $r;
        }
        if (Updater::state()) {
            return $this->back('/admin/sistema', 'C’è già un aggiornamento in corso: completalo o ripristina la versione precedente.', 'error');
        }
        $f = $_FILES['package'] ?? null;
        if (!is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return $this->back('/admin/sistema', 'Caricamento del pacchetto non riuscito (limite upload del server: ' . ini_get('upload_max_filesize') . ').', 'error');
        }
        $tmp = STORAGE_PATH . '/tmp/update-' . bin2hex(random_bytes(6)) . '.zip';
        move_uploaded_file($f['tmp_name'], $tmp);
        try {
            [$m, $err] = Updater::verify($tmp);
            if ($err) {
                Audit::log('update.rejected', $err);
                return $this->back('/admin/sistema', $err, 'error');
            }
            // Backup del database prima di modificare qualsiasi cosa (senza media, che l'aggiornamento non tocca).
            $db = basename(Backup::export(false, 'pre-aggiornamento-' . GF_VERSION));
            Audit::log('update.start', GF_VERSION . ' → ' . $m['version'] . " (backup $db)");
            if ($err = Updater::apply($tmp, $m, Auth::id())) {
                Audit::log('update.failed', $err);
                return $this->back('/admin/sistema', $err, 'error');
            }
        } finally {
            @unlink($tmp);
        }
        // Le migrazioni girano in una nuova richiesta, con il codice appena installato.
        return Response::redirect('/admin/sistema/completa', 303);
    }

    public function complete(): Response
    {
        if ($r = $this->guard(false)) {
            return $r;
        }
        if (!Updater::state()) {
            return Response::redirect('/admin/sistema', 303);
        }
        [$ok, $msg] = Updater::finish();
        Audit::log($ok ? 'update.done' : 'update.failed', $msg);
        return $this->back('/admin/sistema', $msg, $ok ? 'ok' : 'error');
    }

    public function rollback(): Response
    {
        if ($r = $this->guard(true)) {
            return $r;
        }
        $err = Updater::rollback();
        Audit::log('update.rollback', $err ?? 'ok');
        return $this->back('/admin/sistema', $err ?? 'Versione precedente ripristinata. Se l’aggiornamento aveva già modificato il database, ripristina anche il backup “pre-aggiornamento”.', $err ? 'error' : 'ok');
    }

    public function backup(): Response
    {
        if ($r = $this->guard(true)) {
            return $r;
        }
        set_time_limit(300);
        $name = basename(Backup::export(isset($_POST['media'])));
        Audit::log('backup.export', $name);
        return $this->back('/admin/sistema#backup', "Backup creato: $name");
    }

    public function download(): Response
    {
        $name = (string) ($_GET['name'] ?? '');
        if ($r = $this->guard(true)) {
            return $r;
        }
        $path = Backup::path($name);
        if (!$path) {
            return (new DashboardController())->notFound();
        }
        Audit::log('backup.download', $name);
        // Invio a blocchi: niente caricamento in memoria di file grandi.
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/zip');
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
        exit;
    }

    public function restore(): Response
    {
        if ($r = $this->guard(true)) {
            return $r;
        }
        set_time_limit(600);
        $uploaded = null;
        if (($name = (string) ($_POST['name'] ?? '')) !== '') {
            $path = Backup::path($name);
        } else {
            $f = $_FILES['backup'] ?? null;
            if (!is_array($f) || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                return $this->back('/admin/sistema#backup', 'Caricamento non riuscito. Per file grandi copialo via FTP in app/storage/backups e ripristinalo dall’elenco.', 'error');
            }
            $path = $uploaded = Backup::dir() . '/caricato-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.zip';
            move_uploaded_file($f['tmp_name'], $path);
        }
        if (!$path) {
            return $this->back('/admin/sistema#backup', 'Backup non trovato.', 'error');
        }
        [$err, $safety] = Backup::restore($path);
        if ($err && $uploaded && !$safety) {
            @unlink($uploaded); // file rifiutato in validazione: non conservarlo
        }
        Audit::log($err ? 'backup.restore_failed' : 'backup.restore', basename($path) . ($err ? ": $err" : ''));
        return $this->back('/admin/sistema#backup', $err ?? 'Contenuti ripristinati. Backup di sicurezza dello stato precedente: ' . $safety, $err ? 'error' : 'ok');
    }

    public function deleteBackup(): Response
    {
        $name = (string) ($_POST['name'] ?? '');
        if ($r = $this->guard(true)) {
            return $r;
        }
        $path = Backup::path($name);
        if ($path) {
            unlink($path);
            Audit::log('backup.delete', $name);
        }
        return $this->back('/admin/sistema#backup', $path ? 'Backup eliminato.' : 'Backup non trovato.', $path ? 'ok' : 'error');
    }
}
