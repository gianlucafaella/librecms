<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Core\Audit;
use GF\Mail\Mailer;
use GF\Repositories\Settings;

/**
 * Modulo shop, email degli ordini (come WooCommerce): al cliente a ogni cambio di stato con un modello,
 * al negozio per ogni nuovo ordine. Oggetto e testo modificabili nel pannello (segnaposto tra graffe);
 * il riepilogo dell'ordine, le coordinate del bonifico, i download e il tracking sono aggiunti in automatico.
 * Un invio non riuscito non blocca l'ordine: resta nel registro solo il numero dell'ordine.
 */
final class OrderMail
{
    public const TEMPLATES = [
        'on-hold' => ['Ordine ricevuto', 'Ordine {numero} ricevuto', "Ciao {nome},\ngrazie per l’ordine {numero} su {negozio}. Lo prepariamo appena riceviamo il pagamento."],
        'processing' => ['Pagamento ricevuto', 'Ordine {numero}: pagamento ricevuto', "Ciao {nome},\nabbiamo ricevuto il pagamento dell’ordine {numero}: lo stiamo preparando."],
        'shipped' => ['Ordine spedito', 'Ordine {numero} spedito', "Ciao {nome},\nl’ordine {numero} è stato affidato a {corriere}. Numero di spedizione: {tracking}\nSegui la spedizione: {link_tracking}"],
        'completed' => ['Ordine completato', 'Ordine {numero} completato', "Ciao {nome},\nl’ordine {numero} è completato. Grazie per aver scelto {negozio}!"],
        'cancelled' => ['Ordine annullato', 'Ordine {numero} annullato', "Ciao {nome},\nl’ordine {numero} è stato annullato. Per qualsiasi dubbio rispondi a questa email."],
        'refunded' => ['Ordine rimborsato', 'Ordine {numero} rimborsato', "Ciao {nome},\nl’ordine {numero} è stato rimborsato: l’accredito segue i tempi del metodo di pagamento usato."],
        'admin' => ['Nuovo ordine (al negozio)', 'Nuovo ordine {numero} — {totale}', "Nuovo ordine {numero} da {nome} ({email}): {totale}, stato «{stato}».\nGestiscilo nel pannello: {link_admin}"],
    ];

    /** [oggetto, testo] del modello, personalizzato o predefinito. */
    public static function template(string $key): array
    {
        [, $subject, $body] = self::TEMPLATES[$key];
        return [Settings::get("shop_mail_{$key}_subject") ?: $subject, Settings::get("shop_mail_{$key}_body") ?: $body];
    }

    public static function enabled(string $key): bool
    {
        return Settings::get("shop_mail_{$key}_off") !== '1';
    }

    /** Dopo un cambio di stato (Orders::setStatus). */
    public static function statusChanged(int $id, string $from, string $to): void
    {
        if (!Mailer::configured()) {
            return;
        }
        $o = \GF\Core\Database::one('SELECT * FROM gf_orders WHERE id = ?', [$id]);
        if (!$o) {
            return;
        }
        if (isset(self::TEMPLATES[$to]) && self::enabled($to)) {
            self::send($o, $to, $o['email']);
        }
        $notify = Settings::get('shop_notify_email') ?: Settings::get('mail_from');
        if ($from === 'pending' && in_array($to, ['on-hold', 'processing', 'completed'], true) && self::enabled('admin') && filter_var($notify, FILTER_VALIDATE_EMAIL)) {
            self::send($o, 'admin', $notify);
        }
    }

    private static function send(array $o, string $key, string $to): void
    {
        $b = json_data($o['billing']) ?: [];
        $vars = ['{numero}' => $o['number'], '{nome}' => $b['name'] ?? '', '{email}' => $o['email'], '{negozio}' => Settings::get('site_name'),
            '{totale}' => Shop::money((int) $o['total']), '{stato}' => Orders::STATUSES[$o['status']] ?? $o['status'], '{link}' => url('/ordine/' . $o['token'] . '/'),
            '{link_admin}' => url('/admin/ordini/' . $o['id']), '{corriere}' => (string) $o['tracking_carrier'], '{tracking}' => (string) $o['tracking_number'],
            '{link_tracking}' => (string) $o['tracking_url']];
        [$subject, $body] = self::template($key);
        $subject = str_replace(["\r", "\n"], ' ', strtr($subject, $vars));
        $text = strtr($body, $vars) . "\n\n" . self::summary($o, $key !== 'admin');
        try {
            Mailer::send($to, $subject, $text);
        } catch (\Throwable) {
            Audit::log('order.mail_failed', $o['number'] . ' ' . $key);
        }
    }

    /** Riepilogo in testo semplice: righe, totali, coordinate del bonifico, download, link all'ordine. */
    public static function summary(array $o, bool $customer): string
    {
        $lines = ['Ordine ' . $o['number'] . ' — ' . (Orders::STATUSES[$o['status']] ?? $o['status']), str_repeat('-', 40)];
        foreach (Orders::items((int) $o['id']) as $i) {
            $lines[] = (int) $i['qty'] . ' × ' . $i['name'] . ($i['variant_label'] ? ' (' . $i['variant_label'] . ')' : '') . ' — ' . Shop::money((int) $i['total']);
        }
        if ($o['discount']) {
            $lines[] = 'Sconto ' . $o['coupon_code'] . ': −' . Shop::money((int) $o['discount']);
        }
        if ($o['shipping_method']) {
            $lines[] = 'Spedizione (' . $o['shipping_method'] . '): ' . ($o['shipping_total'] ? Shop::money((int) $o['shipping_total']) : 'gratuita');
        }
        $lines[] = 'Totale: ' . Shop::money((int) $o['total']) . ($o['prices_include_tax'] ? ' (di cui IVA ' . Shop::money((int) $o['tax_total']) . ')' : ' (IVA ' . Shop::money((int) $o['tax_total']) . ' inclusa nel totale)');
        if ($o['payment_method']) {
            $lines[] = 'Pagamento: ' . (Payments::METHODS[$o['payment_method']] ?? $o['payment_method']);
        }
        if ($customer && $o['payment_method'] === 'bank' && $o['status'] === 'on-hold') {
            array_push($lines, '', 'Coordinate per il bonifico:', 'Intestatario: ' . Settings::get('shop_bank_holder'), 'IBAN: ' . Settings::get('shop_bank_iban'));
            if (Settings::get('shop_bank_bic') !== '') {
                $lines[] = 'BIC/SWIFT: ' . Settings::get('shop_bank_bic');
            }
            array_push($lines, 'Importo: ' . Shop::money((int) $o['total']), 'Causale: Ordine ' . $o['number']);
            if (Settings::get('shop_bank_note') !== '') {
                $lines[] = Settings::get('shop_bank_note');
            }
        }
        if ($customer && ($downloads = Orders::downloads((int) $o['id']))) {
            $lines[] = '';
            $lines[] = 'I tuoi download:';
            foreach ($downloads as $d) {
                $lines[] = $d['name'] . ': ' . url('/download/' . $d['token'] . '/');
            }
        }
        if ($o['tracking_number']) {
            $lines[] = '';
            $lines[] = 'Spedizione: ' . trim($o['tracking_carrier'] . ' ' . $o['tracking_number']) . ($o['tracking_url'] ? ' — ' . $o['tracking_url'] : '');
        }
        if ($customer) {
            $lines[] = '';
            $lines[] = 'Segui l’ordine: ' . url('/ordine/' . $o['token'] . '/');
        }
        return implode("\n", $lines);
    }
}
