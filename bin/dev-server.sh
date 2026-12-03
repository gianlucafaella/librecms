#!/bin/sh
# Server di sviluppo locale (PHP portatile in tools/).
#   bin/dev-server.sh                  gianlucafaella  → http://localhost:8080
#   bin/dev-server.sh culturasommersa  altro sito      → http://localhost:8081 (dati in sites/<id>/.dev/)
#   PORT=8085 PHP_BIN=tools/php82/php.exe bin/dev-server.sh eucms  porta e PHP diversi
cd "$(dirname "$0")/.."
SITE="${1:-gianlucafaella}"
if [ "$SITE" = "gianlucafaella" ]; then
    exec tools/php/php.exe -d upload_max_filesize=12M -d post_max_size=64M -S localhost:8080 -t public public/router-dev.php
fi
[ -f "sites/$SITE/site.php" ] || { echo "Profilo mancante: sites/$SITE/site.php"; exit 1; }
mkdir -p "sites/$SITE/.dev/config" "sites/$SITE/.dev/storage" "sites/$SITE/.dev/public/media"
cp -n public/media/.htaccess "sites/$SITE/.dev/public/media/" 2>/dev/null
export GF_SITE="$SITE"
# Chiave pubblica di rilascio (in produzione arriva con lo ZIP): senza, il caricamento degli aggiornamenti in Sistema è disattivato.
KEY="$HOME/.librecms/release-signing.key"
[ "$SITE" != eucms ] || [ -f "sites/$SITE/.dev/config/release.pub" ] || [ ! -f "$KEY" ] || ${PHP_BIN:-tools/php/php.exe} -r 'echo base64_encode(sodium_crypto_sign_publickey_from_secretkey(base64_decode(trim(file_get_contents($argv[1]))))), PHP_EOL;' "$KEY" > "sites/$SITE/.dev/config/release.pub"
exec ${PHP_BIN:-tools/php/php.exe} -d upload_max_filesize=12M -d post_max_size=64M -S localhost:${PORT:-8081} -t "sites/$SITE/.dev/public" public/router-dev.php
