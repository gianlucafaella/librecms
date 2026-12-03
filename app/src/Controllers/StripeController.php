<?php
declare(strict_types=1);

namespace GF\Controllers;

use GF\Core\Audit;
use GF\Core\RateLimiter;
use GF\Core\Response;
use GF\Modules\Stripe;

/**
 * Modulo stripe, lato pubblico: avvio della donazione e webhook.
 * Il form di donazione sta su pagine in cache (senza sessione): al posto del token CSRF
 * si verifica che la richiesta arrivi dal sito stesso (Origin/Referer), più honeypot e limite per IP.
 */
final class StripeController
{
    public function donate(): Response
    {
        $back = fn (string $err) => Response::redirect('/sostienici/?esito=' . $err . '#dona', 303);
        if (!same_origin_request()) {
            return new Response('Richiesta non valida.', 400, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        if (($_POST['website'] ?? '') !== '') { // honeypot: i bot compilano tutti i campi
            return $back('errore');
        }
        if (!(new RateLimiter(10, 900))->hit('donate|' . client_ip())) {
            return $back('troppe');
        }
        if (!Stripe::ready()) {
            return $back('non-attivo');
        }
        $amount = is_string($_POST['amount'] ?? null) ? $_POST['amount'] : '';
        if ($amount === 'altro') {
            $amount = is_string($_POST['custom'] ?? null) ? $_POST['custom'] : '';
        }
        $amount = str_replace(',', '.', trim($amount));
        $cents = preg_match('/^\d{1,5}(\.\d{1,2})?$/', $amount) ? (int) round((float) $amount * 100) : 0;
        if ($cents < Stripe::MIN_CENTS || $cents > Stripe::MAX_CENTS) {
            return $back('importo');
        }
        $monthly = ($_POST['frequency'] ?? '') === 'monthly' && Stripe::recurringEnabled();
        $url = Stripe::checkout($cents, $monthly, !empty($_POST['public']));
        if ($url === null) {
            Audit::log('stripe.checkout_failed', (string) $cents);
            return $back('errore');
        }
        return Response::redirect($url, 303);
    }

    public function webhook(): Response
    {
        $json = fn (int $code, string $msg) => new Response(json_encode(['message' => $msg], JSON_UNESCAPED_UNICODE), $code, ['Content-Type' => 'application/json']);
        $payload = (string) file_get_contents('php://input', false, null, 0, 512 * 1024);
        $header = (string) ($_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '');
        $mode = null;
        foreach (['live', 'test'] as $m) {
            if (Stripe::verifySignature($payload, $header, Stripe::secret('whsec', $m))) {
                $mode = $m;
                break;
            }
        }
        $event = json_decode($payload, true);
        if ($mode === null || !is_array($event) || (bool) ($event['livemode'] ?? false) !== ($mode === 'live')) {
            return $json(400, 'Firma non valida');
        }
        $new = Stripe::handle($event);
        return $json(200, $new ? 'ok' : 'già elaborato');
    }
}
