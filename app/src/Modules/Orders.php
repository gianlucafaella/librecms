<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Core\Database as DB;

/**
 * Modulo shop, ordini: creazione dal carrello (prezzi e totali congelati nelle righe dell'ordine).
 * Stati come WooCommerce. La pagina pubblica dell'ordine usa un token casuale di 64 caratteri.
 */
final class Orders
{
    public const STATUSES = ['pending' => 'In attesa di pagamento', 'processing' => 'In lavorazione', 'on-hold' => 'In sospeso', 'shipped' => 'Spedito',
        'completed' => 'Completato', 'cancelled' => 'Annullato', 'refunded' => 'Rimborsato', 'failed' => 'Fallito'];

    /**
     * Crea l'ordine in attesa e impegna subito lo stock (stock_reduced = 1): due clienti non possono comprare
     * gli ultimi pezzi. Restituisce null se nel frattempo una riga non ha più abbastanza pezzi.
     * @param array $t totali di Cart::totals
     * @param array $c cliente: email, phone, billing (array), shipping (?array), notes, customer_id
     */
    public static function create(array $t, array $c): ?array
    {
        self::releaseStale();
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $now = date('Y-m-d H:i:s');
            $id = DB::insert('gf_orders', [
                'token' => bin2hex(random_bytes(32)), 'status' => 'pending', 'customer_id' => $c['customer_id'] ?? null,
                'email' => mb_strtolower((string) $c['email']), 'phone' => ($c['phone'] ?? '') ?: null,
                'billing' => json_encode($c['billing'], JSON_UNESCAPED_UNICODE), 'shipping' => $c['shipping'] ? json_encode($c['shipping'], JSON_UNESCAPED_UNICODE) : null,
                'notes' => ($c['notes'] ?? '') ?: null, 'currency' => Shop::currency(), 'prices_include_tax' => (int) $t['incl'],
                'subtotal' => $t['subtotal'], 'discount' => $t['discount'], 'shipping_total' => $t['shipping'], 'tax_total' => $t['tax'], 'total' => $t['total'],
                'coupon_code' => $t['coupon']['code'] ?? null, 'shipping_method' => $t['rate']['name'] ?? null, 'payment_method' => $c['payment'] ?? null,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            DB::run('UPDATE gf_orders SET number = ? WHERE id = ?', [date('Y') . '-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT), $id]);
            $hold = [];
            foreach ($t['lines'] as $l) {
                DB::insert('gf_order_items', [
                    'order_id' => $id, 'product_id' => (int) $l['product']['id'], 'variant_id' => $l['variant'] ? (int) $l['variant']['id'] : null,
                    'name' => $l['product']['name'], 'variant_label' => $l['variant']['label'] ?? null, 'sku' => ($l['variant']['sku'] ?? null) ?: $l['product']['sku'],
                    'qty' => $l['qty'], 'unit_price' => $l['unit'], 'total' => $l['total'], 'tax' => $l['tax'], 'tax_rate' => $l['rate'], 'digital' => (int) $l['digital'],
                ]);
                $hold[] = ['product_id' => (int) $l['product']['id'], 'variant_id' => $l['variant'] ? (int) $l['variant']['id'] : null, 'qty' => $l['qty']];
            }
            if (!self::moveStock($hold, -1)) {
                $pdo->rollBack();
                return null;
            }
            DB::run('UPDATE gf_orders SET stock_reduced = 1 WHERE id = ?', [$id]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        foreach ($t['lines'] as $l) {
            Shop::refresh((int) $l['product']['id']);
        }
        \GF\Core\Cache::contentChanged();
        return DB::one('SELECT * FROM gf_orders WHERE id = ?', [$id]);
    }

    /**
     * Scala (sign -1) o restituisce (+1) lo stock delle righe. Con -1 tutte le righe sono bloccate (FOR UPDATE) e controllate
     * prima di scrivere: se una non ha abbastanza pezzi non si scala nulla e restituisce false. Ordine di blocco fisso
     * (prodotto, variante) per evitare stalli fra ordini concorrenti. Va chiamata dentro una transazione.
     */
    private static function moveStock(array $items, int $sign): bool
    {
        usort($items, fn ($a, $b) => [(int) $a['product_id'], (int) ($a['variant_id'] ?? 0)] <=> [(int) $b['product_id'], (int) ($b['variant_id'] ?? 0)]);
        $plan = [];
        foreach ($items as $i) {
            if (!empty($i['variant_id'])) {
                $r = DB::one('SELECT v.stock, p.backorders FROM gf_product_variants v JOIN gf_products p ON p.id = v.product_id WHERE v.id = ? FOR UPDATE', [(int) $i['variant_id']]);
                $sql = 'UPDATE gf_product_variants SET stock = stock + ? WHERE id = ? AND stock IS NOT NULL';
                $id = (int) $i['variant_id'];
            } elseif (!empty($i['product_id'])) {
                $r = DB::one('SELECT IF(manage_stock = 1, stock, NULL) AS stock, backorders FROM gf_products WHERE id = ? FOR UPDATE', [(int) $i['product_id']]);
                $sql = 'UPDATE gf_products SET stock = stock + ? WHERE id = ? AND manage_stock = 1';
                $id = (int) $i['product_id'];
            } else {
                continue;
            }
            if (!$r) {
                continue;
            }
            $qty = (int) $i['qty'];
            if ($sign < 0 && $r['stock'] !== null && !$r['backorders'] && (int) $r['stock'] < $qty) {
                return false;
            }
            $plan[] = [$sql, $sign * $qty, $id];
        }
        foreach ($plan as [$sql, $delta, $id]) {
            DB::run($sql, [$delta, $id]);
        }
        return true;
    }

    /** Ordini mai avviati verso il gateway (nessun riferimento di pagamento) lasciati in attesa: dopo 30 minuti lo stock torna disponibile. */
    public static function releaseStale(): void
    {
        foreach (DB::all("SELECT id FROM gf_orders WHERE status = 'pending' AND payment_ref IS NULL AND created_at < ? LIMIT 50",
            [date('Y-m-d H:i:s', time() - 1800)]) as $o) {
            self::setStatus((int) $o['id'], 'failed', ['pending']);
        }
    }

    /** Stati che impegnano la merce (stock scalato) e stati che la restituiscono, come WooCommerce. */
    public const HOLDS_STOCK = ['on-hold', 'processing', 'shipped', 'completed'];
    public const RELEASES_STOCK = ['cancelled', 'refunded', 'failed'];

    /**
     * Cambia stato in transazione (riga bloccata: webhook e ritorno del cliente possono arrivare insieme),
     * scalando o restituendo lo stock. Con $from il cambio avviene solo se lo stato attuale è tra quelli indicati.
     */
    public static function setStatus(int $id, string $status, array $from = [], array $set = []): bool
    {
        $pdo = DB::pdo();
        $pdo->beginTransaction();
        try {
            $o = DB::one('SELECT status, stock_reduced FROM gf_orders WHERE id = ? FOR UPDATE', [$id]);
            if (!$o || !isset(self::STATUSES[$status]) || ($from && !in_array($o['status'], $from, true))) {
                $pdo->rollBack();
                return false;
            }
            $sign = match (true) {
                !$o['stock_reduced'] && in_array($status, self::HOLDS_STOCK, true) => -1,
                $o['stock_reduced'] && in_array($status, self::RELEASES_STOCK, true) => 1,
                default => 0,
            };
            $products = [];
            $items = $sign ? self::items($id) : [];
            if ($sign && !self::moveStock($items, $sign)) {
                // Stock esaurito dopo la chiusura del pagamento (scadenza o annullo già restituiti): nessun pezzo scalato,
                // l'ordine va verificato a mano nel pannello.
                $status = 'on-hold';
                $sign = 0;
            }
            if ($sign) {
                $set['stock_reduced'] = $sign < 0 ? 1 : 0;
            }
            foreach ($items as $i) {
                $products[(int) $i['product_id']] = true;
            }
            $set = ['status' => $status, 'updated_at' => date('Y-m-d H:i:s')] + $set;
            DB::run('UPDATE gf_orders SET ' . implode(', ', array_map(fn ($k) => "`$k` = ?", array_keys($set))) . ' WHERE id = ?', [...array_values($set), $id]);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        foreach (array_keys($products) as $pid) {
            if ($pid) {
                Shop::refresh($pid);
            }
        }
        if ($products) {
            \GF\Core\Cache::contentChanged();
        }
        if ($o['status'] !== $status) {
            if (in_array($status, ['processing', 'shipped', 'completed'], true)) {
                self::grantDownloads($id);
            }
            OrderMail::statusChanged($id, $o['status'], $status);
        }
        return true;
    }

    /** Corrieri con link di tracciamento ({n} = numero di spedizione); altri corrieri: link inserito a mano. */
    public const CARRIERS = [
        'Poste Italiane' => 'https://www.poste.it/cerca/index.html#/risultati-spedizioni/{n}',
        'BRT' => 'https://vas.brt.it/vas/sped_det_show.hsm?referer=sped_numspe_par.htm&Nspediz={n}',
        'DHL' => 'https://www.dhl.com/it-it/home/tracciabilita.html?tracking-id={n}',
        'UPS' => 'https://www.ups.com/track?loc=it_IT&tracknum={n}',
        'FedEx' => 'https://www.fedex.com/fedextrack/?trknbr={n}',
    ];

    /** Link di download dei prodotti digitali di un ordine pagato (una sola volta per ordine). */
    public static function grantDownloads(int $id): void
    {
        if (DB::value('SELECT COUNT(*) FROM gf_order_downloads WHERE order_id = ?', [$id])) {
            return;
        }
        foreach (DB::all('SELECT i.name, i.product_id, p.file_path, p.file_name, p.download_limit, p.download_days FROM gf_order_items i JOIN gf_products p ON p.id = i.product_id
            WHERE i.order_id = ? AND i.digital = 1 AND p.file_path IS NOT NULL AND p.file_path <> ?', [$id, '']) as $f) {
            DB::insert('gf_order_downloads', ['order_id' => $id, 'product_id' => $f['product_id'], 'name' => $f['name'], 'file_path' => $f['file_path'],
                'file_name' => $f['file_name'] ?: $f['file_path'], 'token' => bin2hex(random_bytes(32)), 'max_downloads' => (int) $f['download_limit'] ?: null,
                'expires_at' => (int) $f['download_days'] ? date('Y-m-d H:i:s', time() + (int) $f['download_days'] * 86400) : null, 'created_at' => date('Y-m-d H:i:s')]);
        }
    }

    public static function downloads(int $id): array
    {
        return DB::all('SELECT * FROM gf_order_downloads WHERE order_id = ? ORDER BY id', [$id]);
    }

    /**
     * Pagamento confermato dal gateway: «completato» se l'ordine ha solo prodotti digitali, altrimenti «in lavorazione».
     * Importo o valuta diversi dall'ordine: «in sospeso» per la verifica manuale.
     */
    public static function markPaid(array $o, int $amount, string $currency, string $ref): bool
    {
        if ($amount !== (int) $o['total'] || strtoupper($currency) !== $o['currency']) {
            return self::setStatus((int) $o['id'], 'on-hold', ['pending', 'failed'], ['payment_ref' => mb_substr($ref, 0, 190)]);
        }
        $physical = DB::value('SELECT COUNT(*) FROM gf_order_items WHERE order_id = ? AND digital = 0', [$o['id']]);
        return self::setStatus((int) $o['id'], $physical ? 'processing' : 'completed', ['pending', 'on-hold', 'failed'],
            ['paid_at' => date('Y-m-d H:i:s'), 'payment_ref' => mb_substr($ref, 0, 190)]);
    }

    public static function byToken(string $token): ?array
    {
        return preg_match('/^[a-f0-9]{64}$/', $token) ? DB::one('SELECT * FROM gf_orders WHERE token = ?', [$token]) : null;
    }

    public static function items(int $orderId): array
    {
        return DB::all('SELECT * FROM gf_order_items WHERE order_id = ? ORDER BY id', [$orderId]);
    }

    /** Indirizzo su più righe per pagine ed email. */
    public static function address(?array $a): array
    {
        if (!$a) {
            return [];
        }
        return array_values(array_filter([
            trim(($a['name'] ?? '') . (($a['company'] ?? '') !== '' ? ' — ' . $a['company'] : '')),
            $a['address'] ?? '',
            trim(($a['postcode'] ?? '') . ' ' . ($a['city'] ?? '') . (($a['province'] ?? '') !== '' ? ' (' . $a['province'] . ')' : '')),
            Cart::COUNTRIES[$a['country'] ?? ''] ?? ($a['country'] ?? ''),
            ($a['tax_code'] ?? '') !== '' ? 'CF/P.IVA ' . $a['tax_code'] : '',
        ], fn ($l) => $l !== ''));
    }
}
