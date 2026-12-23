#!/bin/bash
# Una tantum: permette al .htaccess di sinistropro.it di servire il Markdown agli agenti
# (Accept: text/markdown). Attiva mod_rewrite e mod_headers e mette AllowOverride FileInfo
# nei VirtualHost di sinistropro.it (non tocca login.sinistropro.it).
# Si lancia dal Mac:  ssh -t cristi@srv961648.hstgr.cloud 'bash -s' < site/_stato/apache-markdown.sh
# Di default è una SIMULAZIONE. Per applicare: ssh -t ... 'MODO=ESEGUI bash -s' < ...
set -euo pipefail
DIR=/var/www/html/sinistropro-site
MODO="${MODO:-SIMULA}"
echo "[$MODO] VirtualHost con DocumentRoot $DIR:"
FILES=$(grep -lsE "DocumentRoot[[:space:]]+$DIR/?\$" /etc/apache2/sites-enabled/* || true)
[ -n "$FILES" ] || { echo "Nessun VirtualHost trovato per $DIR: mi fermo."; exit 1; }
for f in $FILES; do
  REALE=$(readlink -f "$f")
  echo "  - $REALE: $(grep -cE 'AllowOverride[[:space:]]+None' "$REALE") righe 'AllowOverride None'"
done
echo "Moduli attivi: $(apache2ctl -M 2>/dev/null | grep -oE 'rewrite_module|headers_module' | tr '\n' ' ')"
if [ "$MODO" != "ESEGUI" ]; then echo "[SIMULAZIONE] Niente modificato. Per applicare: MODO=ESEGUI."; exit 0; fi

for f in $FILES; do
  REALE=$(readlink -f "$f")
  sudo cp "$REALE" "$REALE.bak-$(date +%Y%m%d-%H%M%S)"
  # Solo dentro il blocco <Directory $DIR>.
  sudo sed -i "\#<Directory $DIR/\?>#,\#</Directory>#s#AllowOverride[[:space:]]\+None#AllowOverride FileInfo#" "$REALE"
done
sudo a2enmod -q rewrite headers
if sudo apache2ctl configtest; then
  sudo systemctl reload apache2
  echo "FATTO: Apache ricaricato. Copie di sicurezza dei VirtualHost accanto ai file (.bak-…)."
else
  echo "Configurazione non valida: rimetto le copie di sicurezza."
  for f in $FILES; do REALE=$(readlink -f "$f"); B=$(ls -t "$REALE".bak-* | head -1); sudo cp "$B" "$REALE"; done
  exit 1
fi
