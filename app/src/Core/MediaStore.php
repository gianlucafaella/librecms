<?php
declare(strict_types=1);

namespace GF\Core;

/**
 * Upload sicuro: tipo verificato con fileinfo (non dall'estensione inviata), nome generato dal server,
 * immagini ricodificate con GD (rimuove EXIF/GPS e payload nascosti) e convertite in WebP se supportato.
 */
final class MediaStore
{
    public const MAX_BYTES = 10 * 1024 * 1024;
    public const MAX_WIDTH = 2000;
    /** Video e audio (moduli embeds/podcast): il limite effettivo resta upload_max_filesize di PHP. */
    public const MAX_AV_BYTES = 512 * 1024 * 1024;
    private const AV_TYPES = ['video/mp4' => 'mp4', 'video/webm' => 'webm', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/x-m4a' => 'm4a', 'audio/ogg' => 'ogg'];
    private const TYPES = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'image/avif' => 'avif',
        'application/pdf' => 'pdf',
    ];

    public static function dir(): string
    {
        return PUBLIC_PATH . '/media';
    }

    /** @return array{0: ?int, 1: ?string} [id, errore] */
    public static function store(string $tmp, string $originalName, int $error): array
    {
        if ($error !== UPLOAD_ERR_OK) {
            return [null, $error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE ? 'File troppo grande' : 'Caricamento non riuscito'];
        }
        if (!is_uploaded_file($tmp) && PHP_SAPI !== 'cli') {
            return [null, 'Caricamento non valido'];
        }
        $size = filesize($tmp);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $av = (module('embeds') || module('podcast')) && isset(self::AV_TYPES[$mime]);
        if ($size === false || $size === 0 || $size > ($av ? self::MAX_AV_BYTES : self::MAX_BYTES)) {
            return [null, 'Dimensione non ammessa (max ' . ($av ? '512' : '10') . ' MB)'];
        }
        if (!$av && !isset(self::TYPES[$mime])) {
            return [null, "Tipo di file non ammesso ($mime)"];
        }
        $base = substr(preg_replace('/[^a-z0-9]+/', '-', strtolower(pathinfo($originalName, PATHINFO_FILENAME))) ?: 'file', 0, 60);
        $rel = 'uploads/' . date('Y/m') . '/' . trim($base, '-') . '-' . bin2hex(random_bytes(3));
        @mkdir(self::dir() . '/' . dirname($rel), 0755, true);

        $width = $height = null;
        if ($av) {
            $rel .= '.' . self::AV_TYPES[$mime];
            copy($tmp, self::dir() . '/' . $rel);
        } elseif (str_starts_with($mime, 'image/')) {
            $info = @getimagesize($tmp);
            if (!$info || $info[0] < 1 || $info[0] * $info[1] > 40_000_000) {
                return [null, 'Immagine non valida'];
            }
            if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && function_exists('imagecreatefromstring')) {
                [$rel, $mime, $width, $height] = self::reencode($tmp, $rel, $mime);
            } else {
                $rel .= '.' . self::TYPES[$mime];
                copy($tmp, self::dir() . '/' . $rel);
                [$width, $height] = $info;
            }
        } else {
            if (file_get_contents($tmp, false, null, 0, 5) !== '%PDF-') {
                return [null, 'PDF non valido'];
            }
            $rel .= '.pdf';
            copy($tmp, self::dir() . '/' . $rel);
        }
        @chmod(self::dir() . '/' . $rel, 0644);
        $id = Database::insert('gf_media', [
            'path' => $rel, 'mime' => $mime, 'size' => (int) filesize(self::dir() . '/' . $rel), 'width' => $width, 'height' => $height,
            'alt' => '', 'title' => mb_substr(pathinfo($originalName, PATHINFO_FILENAME), 0, 200), 'created_at' => date('Y-m-d H:i:s'),
        ]);
        return [$id, null];
    }

    /** Ricodifica (e ridimensiona) un'immagine. Usa WebP se GD lo supporta. */
    private static function reencode(string $src, string $relNoExt, string $mime): array
    {
        $img = imagecreatefromstring((string) file_get_contents($src));
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $o = (int) (@exif_read_data($src)['Orientation'] ?? 1);
            $img = match ($o) { 3 => imagerotate($img, 180, 0), 6 => imagerotate($img, -90, 0), 8 => imagerotate($img, 90, 0), default => $img };
        }
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w > self::MAX_WIDTH) {
            $nh = (int) round($h * self::MAX_WIDTH / $w);
            $resized = imagecreatetruecolor(self::MAX_WIDTH, $nh);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $img, 0, 0, 0, 0, self::MAX_WIDTH, $nh, $w, $h);
            $img = $resized;
            [$w, $h] = [self::MAX_WIDTH, $nh];
        }
        imagesavealpha($img, true);
        if (function_exists('imagewebp')) {
            imagewebp($img, self::dir() . '/' . $relNoExt . '.webp', 82);
            return [$relNoExt . '.webp', 'image/webp', $w, $h];
        }
        $ext = $mime === 'image/png' ? 'png' : 'jpg';
        $ext === 'png' ? imagepng($img, self::dir() . "/$relNoExt.png", 8) : imagejpeg($img, self::dir() . "/$relNoExt.jpg", 85);
        return ["$relNoExt.$ext", $ext === 'png' ? 'image/png' : 'image/jpeg', $w, $h];
    }

    /**
     * Converte in WebP le immagini JPEG/PNG già presenti (es. importate da WordPress)
     * e aggiorna i riferimenti nel database. Gli originali restano sul disco.
     */
    public static function optimizeExisting(): array
    {
        if (!function_exists('imagewebp')) {
            return ['converted' => 0, 'saved' => 0, 'error' => 'GD senza supporto WebP'];
        }
        $converted = 0;
        $saved = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::dir() . '/uploads', \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (!preg_match('/\.(jpe?g|png)$/i', $file->getFilename())) {
                continue;
            }
            $abs = $file->getPathname();
            $webpAbs = preg_replace('/\.(jpe?g|png)$/i', '.webp', $abs);
            if (is_file($webpAbs)) {
                continue;
            }
            $img = @imagecreatefromstring((string) file_get_contents($abs));
            if (!$img) {
                continue;
            }
            imagepalettetotruecolor($img);
            imagesavealpha($img, true);
            imagewebp($img, $webpAbs, 82);
            if (filesize($webpAbs) >= filesize($abs)) {
                @unlink($webpAbs); // nessun guadagno: si tiene l'originale
                continue;
            }
            $saved += filesize($abs) - filesize($webpAbs);
            $old = str_replace('\\', '/', substr($abs, strlen(self::dir()) + 1));
            $new = preg_replace('/\.(jpe?g|png)$/i', '.webp', $old);
            Database::run('UPDATE gf_media SET path = ?, mime = ?, size = ? WHERE path = ?', [$new, 'image/webp', filesize($webpAbs), $old]);
            foreach (['gf_entries' => ['body'], 'gf_pages' => ['body', 'data']] as $table => $cols) {
                foreach ($cols as $col) {
                    Database::run("UPDATE $table SET $col = REPLACE($col, ?, ?) WHERE $col LIKE ?", ['/media/' . $old, '/media/' . $new, '%/media/' . $old . '%']);
                }
            }
            $converted++;
        }
        Cache::contentChanged();
        return ['converted' => $converted, 'saved' => $saved, 'error' => null];
    }
}
