<?php
declare(strict_types=1);

namespace GF\Core;

/** Template PHP semplici. Le viste usano e() per l'escaping di ogni output. */
final class View
{
    public static function render(string $view, array $data = [], ?string $layout = null): string
    {
        $content = self::partial($view, $data);
        return $layout ? self::partial('layouts/' . $layout, $data + ['content' => $content]) : $content;
    }

    public static function partial(string $view, array $data = []): string
    {
        $file = APP_PATH . '/views/' . $view . '.php';
        if (SITE_OVERLAY && is_file(SITE_OVERLAY . '/app/views/' . $view . '.php')) {
            $file = SITE_OVERLAY . '/app/views/' . $view . '.php';
        }
        // Personalizzazioni dell'utente (app/custom/views): non fanno parte del pacchetto, gli aggiornamenti non le toccano.
        if (is_file(APP_PATH . '/custom/views/' . $view . '.php')) {
            $file = APP_PATH . '/custom/views/' . $view . '.php';
        }
        if (!is_file($file)) {
            throw new \RuntimeException('Vista mancante: ' . $view);
        }
        extract($data, EXTR_SKIP);
        ob_start();
        require $file;
        return (string) ob_get_clean();
    }
}
