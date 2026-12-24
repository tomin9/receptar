#!/bin/sh
# Zabalí plugin na nahratie do WordPressu: sh testy/zip.sh cielovy-priecinok
set -e
cd "$(dirname "$0")/.."; V=$(sed -n "s/^define( 'RCP_VERSION', '\(.*\)' );/\1/p" receptar.php); OUT=$(cd "$1" && pwd)/receptar-$V.zip
T=$(mktemp -d); mkdir "$T/receptar"; cp -r receptar.php index.php README.md includes assets "$T/receptar/"
rm -f "$OUT"; (cd "$T" && zip -qr "$OUT" receptar); echo "$OUT"
