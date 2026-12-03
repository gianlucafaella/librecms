<?php
declare(strict_types=1);

namespace GF\Modules;

use GF\Core\Database as DB;
use GF\Core\Session;
use GF\Repositories\Settings;

/**
 * Modulo shop, carrello: righe in sessione ($_SESSION['cart'] = [chiave => [p, v, q]]), ricalcolate sempre dal database.
 * Totali: sconto del coupon ripartito sulle righe, spedizione per zona, IVA per paese e classe
 * (prezzi IVA inclusa o esclusa, impostazione shop_prices_include_tax). Importi in centesimi.
 */
final class Cart
{
    public const COUNTRIES = ['IT' => 'Italia', 'SM' => 'San Marino', 'VA' => 'Città del Vaticano', 'AT' => 'Austria', 'BE' => 'Belgio', 'BG' => 'Bulgaria',
        'CY' => 'Cipro', 'HR' => 'Croazia', 'DK' => 'Danimarca', 'EE' => 'Estonia', 'FI' => 'Finlandia', 'FR' => 'Francia', 'DE' => 'Germania', 'GR' => 'Grecia',
        'IE' => 'Irlanda', 'LV' => 'Lettonia', 'LT' => 'Lituania', 'LU' => 'Lussemburgo', 'MT' => 'Malta', 'NL' => 'Paesi Bassi', 'PL' => 'Polonia', 'PT' => 'Portogallo',
        'CZ' => 'Repubblica Ceca', 'RO' => 'Romania', 'SK' => 'Slovacchia', 'SI' => 'Slovenia', 'ES' => 'Spagna', 'SE' => 'Svezia', 'HU' => 'Ungheria',
        'CH' => 'Svizzera', 'GB' => 'Regno Unito', 'NO' => 'Norvegia', 'US' => 'Stati Uniti', 'CA' => 'Canada'];
    public const COUPON_TYPES = ['percent' => 'Percentuale', 'fixed' => 'Importo fisso', 'free_shipping' => 'Spedizione gratuita'];
    public const RATE_TYPES = ['flat' => 'Tariffa fissa', 'free' => 'Gratuita sopra una soglia', 'pickup' => 'Ritiro in sede'];
    public const MAX_QTY = 99;
    private const MAX_LINES = 50;
    private static array $rates = [];

    public static function start(): void
    {
        Session::start(SITE['session']);
    }

    public static function items(): array
    {
        return is_array($_SESSION['cart'] ?? null) ? $_SESSION['cart'] : [];
    }

    public static function count(): int
    {
        return array_sum(array_column(self::items(), 'q'));
    }

    public static function clear(): void
    {
        unset($_SESSION['cart'], $_SESSION['coupon']);
    }

    /** Variante scelta dal visitatore con i menu degli attributi. */
    public static function variantFor(int $productId, array $attrs): ?int
    {
        $c = array_map('strval', array_filter($attrs, 'is_string'));
        $id = $c ? DB::value('SELECT id FROM gf_product_variants WHERE product_id = ? AND combo = ? AND enabled = 1', [$productId, Shop::combo($c)]) : null;
        return $id ? (int) $id : null;
    }

    /** @return ?string errore da mostrare, null se aggiunto */
    public static function add(int $productId, ?int $variantId, int $qty): ?string
    {
        $p = DB::one("SELECT * FROM gf_products WHERE id = ? AND status = 'published'", [$productId]);
        if (!$p) {
            return 'Prodotto non disponibile.';
        }
        $v = null;
        if ($p['has_variants']) {
            $v = $variantId ? DB::one('SELECT * FROM gf_product_variants WHERE id = ? AND product_id = ? AND enabled = 1', [$variantId, $productId]) : null;
            if (!$v) {
                return 'Scegli una variante disponibile.';
            }
        }
        if (!Shop::available($p, $v)) {
            return 'Prodotto esaurito.';
        }
        $items = self::items();
        $key = $productId . ':' . (int) ($v['id'] ?? 0);
        if (!isset($items[$key]) && count($items) >= self::MAX_LINES) {
            return 'Il carrello è pieno.';
        }
        $have = (int) ($items[$key]['q'] ?? 0);
        $wanted = min(self::MAX_QTY, max(1, $qty) + $have);
        $max = self::maxQty($p, $v);
        if ($wanted > $max) {
            return "Disponibili solo $max pezzi di «{$p['name']}»" . ($have ? " (nel carrello ne hai già $have)." : '.');
        }
        $items[$key] = ['p' => $productId, 'v' => $v ? (int) $v['id'] : null, 'q' => $wanted];
        $_SESSION['cart'] = $items;
        return null;
    }

    public static function setQty(string $key, int $qty): void
    {
        $items = self::items();
        if (isset($items[$key])) {
            if ($qty < 1) {
                unset($items[$key]);
            } else {
                $items[$key]['q'] = min(self::MAX_QTY, $qty);
            }
            $_SESSION['cart'] = $items;
        }
    }

    /** Quantità massima acquistabile: il magazzino se gestito e senza ordini su esaurito, altrimenti MAX_QTY. */
    public static function maxQty(array $p, ?array $v): int
    {
        $stock = Shop::stockOf($p, $v);
        return $stock !== null && !$p['backorders'] ? max(0, min(self::MAX_QTY, $stock)) : self::MAX_QTY;
    }

    private static function clamp(array $p, ?array $v, int $q): int
    {
        return min($q, self::maxQty($p, $v));
    }

    // --- Regole: IVA, spedizioni, coupon ---------------------------------------------------------

    public static function pricesIncludeTax(): bool
    {
        return Settings::get('shop_prices_include_tax') !== '0';
    }

    public static function storeCountry(): string
    {
        $c = (string) Settings::get('shop_country');
        return isset(self::COUNTRIES[$c]) ? $c : 'IT';
    }

    /** Aliquota (centesimi di punto) per paese e classe: prima quella del paese, poi quella generale '*'. */
    public static function taxRate(string $country, string $class): int
    {
        if (!self::$rates) {
            foreach (DB::all('SELECT country, class, rate FROM gf_tax_rates') as $r) {
                self::$rates[$r['country'] . '|' . $r['class']] = (int) $r['rate'];
            }
            self::$rates['_'] = 0;
        }
        return self::$rates["$country|$class"] ?? self::$rates["*|$class"] ?? self::$rates['*|standard'] ?? 0;
    }

    /** IVA contenuta in un importo (prezzi IVA inclusa) o da aggiungere (prezzi IVA esclusa). */
    public static function taxOf(int $amount, int $rate, bool $included): int
    {
        if ($rate <= 0 || $amount <= 0) {
            return 0;
        }
        return $included ? $amount - (int) round($amount * 10000 / (10000 + $rate)) : (int) round($amount * $rate / 10000);
    }

    /** Tariffe di spedizione della zona del paese (la prima zona che lo elenca, altrimenti quella con «*»). */
    public static function rates(string $country, int $amount): array
    {
        $zone = null;
        foreach (DB::all('SELECT * FROM gf_shipping_zones ORDER BY sort, id') as $z) {
            $list = array_map('trim', explode(',', strtoupper($z['countries'])));
            if (in_array($country, $list, true)) {
                $zone = $z;
                break;
            }
            if (in_array('*', $list, true)) {
                $zone ??= $z;
            }
        }
        if (!$zone) {
            return [];
        }
        return array_values(array_filter(DB::all('SELECT * FROM gf_shipping_rates WHERE zone_id = ? ORDER BY sort, id', [$zone['id']]),
            fn ($r) => $r['type'] !== 'free' || $r['min_total'] === null || $amount >= (int) $r['min_total']));
    }

    /** Coupon valido per subtotale ed email. @return array{0: ?array, 1: ?string} coupon, errore */
    public static function coupon(string $code, int $subtotal, string $email = ''): array
    {
        $c = DB::one('SELECT * FROM gf_coupons WHERE code = ? AND active = 1', [mb_strtoupper(trim($code))]);
        if (!$c) {
            return [null, 'Codice sconto non valido.'];
        }
        $now = date('Y-m-d H:i:s');
        if (($c['starts_at'] && $c['starts_at'] > $now) || ($c['expires_at'] && $c['expires_at'] < $now)) {
            return [null, 'Codice sconto scaduto o non ancora valido.'];
        }
        if ($c['min_total'] !== null && $subtotal < (int) $c['min_total']) {
            return [null, 'Il codice vale per ordini da ' . Shop::money((int) $c['min_total']) . '.'];
        }
        $used = "SELECT COUNT(*) FROM gf_orders WHERE coupon_code = ? AND status NOT IN ('cancelled', 'failed')";
        if ($c['usage_limit'] !== null && (int) DB::value($used, [$c['code']]) >= (int) $c['usage_limit']) {
            return [null, 'Codice sconto esaurito.'];
        }
        if ($email !== '' && $c['per_email_limit'] !== null && (int) DB::value($used . ' AND email = ?', [$c['code'], mb_strtolower($email)]) >= (int) $c['per_email_limit']) {
            return [null, 'Hai già usato questo codice sconto.'];
        }
        return [$c, null];
    }

    // --- Totali -----------------------------------------------------------------------------------

    /**
     * Righe e totali ricalcolati dal database. $ctx: country, rate (id tariffa), coupon, email.
     * @return array{lines: list<array>, subtotal: int, discount: int, shipping: int, tax: int, total: int, rates: list<array>, rate: ?array,
     *     coupon: ?array, country: string, notices: list<string>, needsShipping: bool, incl: bool}
     */
    public static function totals(array $items, array $ctx = []): array
    {
        $country = isset(self::COUNTRIES[$ctx['country'] ?? '']) ? $ctx['country'] : self::storeCountry();
        $incl = self::pricesIncludeTax();
        $lines = [];
        $notices = [];
        foreach ($items as $key => $it) {
            $p = DB::one("SELECT p.*, m.path AS image_path FROM gf_products p LEFT JOIN gf_media m ON m.id = p.image_media_id WHERE p.id = ? AND p.status = 'published'", [(int) ($it['p'] ?? 0)]);
            $v = $p && !empty($it['v']) ? DB::one('SELECT * FROM gf_product_variants WHERE id = ? AND product_id = ? AND enabled = 1', [(int) $it['v'], (int) $p['id']]) : null;
            if (!$p || ($p['has_variants'] && !$v) || (!$p['has_variants'] && !empty($it['v']))) {
                $notices[] = 'Un prodotto non è più disponibile ed è stato tolto dal carrello.';
                continue;
            }
            $q = self::clamp($p, $v, max(1, (int) $it['q']));
            if ($q < (int) $it['q']) {
                $notices[] = $q > 0 ? "Quantità di «{$p['name']}» ridotta a $q (disponibilità)." : "«{$p['name']}» è esaurito ed è stato tolto dal carrello.";
            }
            if ($q < 1) {
                continue;
            }
            $unit = Shop::itemPrice($p, $v)[0];
            $lines[] = ['key' => (string) $key, 'product' => $p, 'variant' => $v, 'qty' => $q, 'unit' => $unit, 'total' => $unit * $q,
                'rate' => self::taxRate($country, (string) $p['tax_class']), 'digital' => (bool) $p['digital'], 'tax' => 0];
        }
        $subtotal = array_sum(array_column($lines, 'total'));

        $coupon = null;
        $discount = 0;
        if (($ctx['coupon'] ?? '') !== '' && $lines) {
            [$coupon, $err] = self::coupon((string) $ctx['coupon'], $subtotal, (string) ($ctx['email'] ?? ''));
            if ($err) {
                $notices[] = $err;
            } elseif ($coupon['type'] === 'percent') {
                $discount = intdiv($subtotal * min(100, (int) $coupon['amount']) + 50, 100);
            } elseif ($coupon['type'] === 'fixed') {
                $discount = min((int) $coupon['amount'], $subtotal);
            }
        }

        $needsShipping = (bool) array_filter($lines, fn ($l) => !$l['digital']);
        $rates = $needsShipping ? self::rates($country, $subtotal - $discount) : [];
        $rate = null;
        foreach ($rates as $r) {
            if ((int) $r['id'] === (int) ($ctx['rate'] ?? 0)) {
                $rate = $r;
            }
        }
        $rate ??= $rates[0] ?? null;
        $shipping = $rate && ($coupon['type'] ?? '') !== 'free_shipping' ? (int) $rate['cost'] : 0;

        $tax = 0;
        $left = $discount;
        $last = array_key_last($lines);
        foreach ($lines as $i => $l) {
            $share = $i === $last ? $left : ($subtotal > 0 ? intdiv($discount * $l['total'], $subtotal) : 0);
            $left -= $share;
            $lines[$i]['tax'] = self::taxOf($l['total'] - $share, $l['rate'], $incl);
            $tax += $lines[$i]['tax'];
        }
        $tax += self::taxOf($shipping, self::taxRate($country, 'standard'), $incl);
        $total = $subtotal - $discount + $shipping + ($incl ? 0 : $tax);
        return compact('lines', 'subtotal', 'discount', 'shipping', 'tax', 'total', 'rates', 'rate', 'coupon', 'country', 'notices', 'needsShipping', 'incl');
    }
}
