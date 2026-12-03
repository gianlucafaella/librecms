<?php
declare(strict_types=1);

namespace GF\Controllers;

use GF\Core\Audit;
use GF\Core\Database as DB;
use GF\Core\RateLimiter;
use GF\Core\Response;
use GF\Modules\Collaborations;
use GF\Repositories\Content;

/** Modulo collaborations, lato pubblico: invio della proposta dal form della pagina /collabora/. */
final class CollaborationsController
{
    public function submit(): Response
    {
        $page = Content::page('collabora');
        if (!$page || !same_origin_request()) {
            return new Response('Richiesta non valida.', 400, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $again = fn (array $errors, int $status = 422) => (new SiteController())->renderPage($page, false, ['form' => ['values' => $_POST, 'errors' => $errors]], $status);
        if (($_POST['website'] ?? '') !== '' || !Collaborations::validToken((string) ($_POST['_t'] ?? ''))) {
            return $again(['Il modulo è scaduto o non è stato compilato correttamente: ricarica la pagina e riprova.'], 400);
        }
        if (!(new RateLimiter(5, 3600))->hit('collab|' . client_ip())) {
            return $again(['Hai inviato troppe proposte in poco tempo: riprova più tardi.'], 429);
        }
        [$row, $errors] = Collaborations::validate($_POST);
        if ($errors) {
            return $again($errors);
        }
        $now = date('Y-m-d H:i:s');
        $id = DB::insert('gf_collaborations', $row + ['status' => 'new', 'consent_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        Audit::log('collab.received', "#$id"); // nel registro solo l'id, non i dati personali
        return Response::redirect('/collabora/?inviata=1#collabora', 303);
    }
}
