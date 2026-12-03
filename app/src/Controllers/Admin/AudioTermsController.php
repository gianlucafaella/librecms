<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Audit;
use GF\Core\Auth;
use GF\Core\Cache;
use GF\Core\Database as DB;
use GF\Core\Response;
use GF\Modules\Audio;

/** Serie dei podcast (modulo podcast) e artisti dei brani (modulo music): amministratori ed editor. */
final class AudioTermsController extends Base
{
    public function __construct(private string $tax)
    {
    }

    private function t(): array
    {
        return Audio::TAX[$this->tax];
    }

    private function input(): array
    {
        return ['name' => $this->in('name'), 'slug' => $this->in('slug'), 'description' => $this->in('description'), 'cover_media_id' => $this->in('cover_media_id')];
    }

    public function index(): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        $t = $this->t();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            [$id, $errors] = Audio::save($this->tax, null, $this->input());
            if ($errors) {
                return $this->back('/admin/' . $t['admin'], implode(' ', $errors), 'error');
            }
            Cache::contentChanged();
            Audit::log($this->tax . '.create', "#$id " . $this->in('name'));
            return $this->back('/admin/' . $t['admin'] . '/' . $id, 'Creato. Aggiungi descrizione e immagine.');
        }
        return $this->view('audio-terms', ['t' => $t, 'rows' => Audio::all($this->tax)], $t['plural']);
    }

    public function edit(int $id): Response
    {
        if (Auth::isAuthor()) {
            return $this->forbidden();
        }
        $t = $this->t();
        $row = Audio::find($this->tax, $id);
        if (!$row) {
            return (new DashboardController())->notFound();
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if ($this->in('action') === 'delete') {
                Audio::delete($this->tax, $id);
                Cache::contentChanged();
                Audit::log($this->tax . '.delete', "#$id {$row['name']}");
                return $this->back('/admin/' . $t['admin'], 'Eliminato. I contenuti collegati restano pubblicati.');
            }
            [, $errors] = Audio::save($this->tax, $id, $this->input());
            if ($errors) {
                return $this->back('/admin/' . $t['admin'] . '/' . $id, implode(' ', $errors), 'error');
            }
            Cache::contentChanged();
            Audit::log($this->tax . '.update', "#$id " . $this->in('name'));
            return $this->back('/admin/' . $t['admin'] . '/' . $id, 'Salvato.');
        }
        return $this->view('audio-term-form', [
            't' => $t, 'row' => $row,
            'media' => DB::all("SELECT id, path, alt FROM gf_media WHERE mime LIKE 'image/%' ORDER BY id DESC"),
        ], 'Modifica: ' . $row['name']);
    }
}
