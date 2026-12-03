<?php
declare(strict_types=1);

namespace GF\Controllers\Admin;

use GF\Core\Auth;
use GF\Core\Response;
use GF\Core\Session;
use GF\Core\View;

abstract class Base
{
    protected function view(string $view, array $data = [], string $title = '', int $status = 200): Response
    {
        $html = View::render('admin/' . $view, $data + ['user' => Auth::user(), 'title' => $title, 'flash' => Session::flash('msg'), 'flashType' => Session::flash('type') ?? 'ok'], 'admin');
        return Response::html($html, $status);
    }

    protected function back(string $to, ?string $msg = null, string $type = 'ok'): Response
    {
        if ($msg !== null) {
            Session::flash('msg', $msg);
            Session::flash('type', $type);
        }
        return Response::redirect($to, 303);
    }

    protected function in(string $key, string $default = ''): string
    {
        $v = $_POST[$key] ?? $default;
        return is_string($v) ? trim($v) : $default;
    }

    public function forbiddenPage(): Response
    {
        return $this->forbidden();
    }

    protected function forbidden(): Response
    {
        return $this->view('message', ['text' => 'Non hai i permessi per questa sezione.'], 'Accesso negato', 403);
    }

    /** Operazioni sensibili: richiedono password + codice 2FA negli ultimi 5 minuti. */
    protected function needsReauth(string $returnTo): ?Response
    {
        return Auth::recentlyAuthenticated() ? null : Response::redirect('/admin/reauth?next=' . rawurlencode($returnTo), 303);
    }

    public static function slugify(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, ['à' => 'a', 'á' => 'a', 'è' => 'e', 'é' => 'e', 'ì' => 'i', 'í' => 'i', 'ò' => 'o', 'ó' => 'o', 'ù' => 'u', 'ú' => 'u', 'ë' => 'e', 'ç' => 'c', '’' => '', "'" => '']);
        $text = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : $text;
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        return trim(substr((string) $text, 0, 180), '-');
    }
}
